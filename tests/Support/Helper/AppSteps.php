<?php declare(strict_types=1);

namespace Tests\Support\Helper;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordRequestEntity;
use App\Model\Enum\LinkState;
use App\Service\PasswordResetLinkException;
use Codeception\Module;
use Codeception\TestInterface;
use Contributte\Codeception\Module\NetteApplicationModule;
use Contributte\Codeception\Module\NetteDIModule;
use DateTimeImmutable;
use Nette\Application\BadRequestException;
use Nette\Security\Passwords;
use PHPUnit\Framework\Assert;
use Tests\Support\Data\DefaultLanguage;

/**
 * The steps of the application every suite with the container and the database shares (Integration, Mutation): an account for a
 * test, the login form, the EntityManager, the sent mails. They are a module, not a class of an actor, so that every actor
 * (IntegrationTester, MutationTester) gets them without a base class or a trait (AGENTS.md "Composition, not inheritance").
 * Listed after NetteDIModule, NetteApplicationModule and CleanupTestData in the suite yml.
 */
class AppSteps extends Module
{
    /** the password of the users made by createUser() */
    public const string PASSWORD = 'Abcdefgh1234!x';

    /** no way through the application is this long: more redirects are a loop */
    private const int MAX_REDIRECTS = 10;

    /**
     * `mailDir`: the directory of the mails when the application runs outside the test process (the E2E suite: the web server writes
     * them to `temp/web-test/mails`), relative to the `tests` directory. Without it the mails are in `mails` of the temp directory of the suite.
     *
     * @var array<mixed, mixed>
     */
    #[\Override]
    protected array $config = ['mailDir' => ''];

    /** the temp directory of the suite (its own for every suite) */
    private string $tempDir;

    /** the directory the dev mailer writes the mails to */
    private string $mailDir;

    /**
     * @param array<mixed> $settings
     */
    public function _beforeSuite(array $settings = []) : void
    {
        $suiteDir = $settings['path'];
        $moduleTempDir = $this->di()->_getConfig('tempDir');
        assert(is_string($suiteDir) && is_string($moduleTempDir));

        $this->tempDir = rtrim($suiteDir, '/') . '/' . $moduleTempDir;
        $configured = $this->config['mailDir'];
        assert(is_string($configured));
        $this->mailDir = $configured === '' ? $this->tempDir . '/mails' : rtrim($suiteDir, '/') . '/' . $configured;
    }

    /**
     * The browser of the test process follows redirects without a limit: a page that redirects to itself would hang the run
     * instead of failing the test (`make infection` then only reports a timeout).
     */
    #[\Override]
    public function _before(TestInterface $test) : void
    {
        if ($this->hasModule(NetteApplicationModule::class)) {
            $this->limitRedirects();
        }
    }

    public function limitRedirects() : void
    {
        $client = $this->browser()->client;
        // setMaxRedirects() turns following ON as well: a test or a suite that has it off keeps it off
        $following = $client->isFollowingRedirects();
        $client->setMaxRedirects(self::MAX_REDIRECTS);
        $client->followRedirects($following);
    }

    /**
     * The fixture admin TestUsername logs in (the login form of the application, in the test process).
     */
    public function loginAsAdmin() : void
    {
        $this->login('TestUsername', 'secret');
    }

    public function login(string $username, string $password) : void
    {
        $browser = $this->browser();
        $browser->amOnPage('/web.user.login/');
        $browser->submitForm(
            '#frm-loginForm',
            [
                'username' => $username,
                'password' => $password,
            ],
        );
        $browser->seeResponseCodeIs(200);
        $browser->see('Úspěšně přihlášen');
    }

    /**
     * An account for the test (password PASSWORD, removed after the test by CleanupTestData), optionally with a fixture role.
     */
    public function createUser(string $label, bool $active = true, ?string $role = null) : UserEntity
    {
        $em = $this->em();
        $tag = $label . random_int(100000, 999999);

        $user = new UserEntity(new DateTimeImmutable());
        $user->language = new DefaultLanguage()->of($em);
        $user->name = 'In';
        $user->surname = 'Process';
        $user->username = $tag;
        $user->email = strtolower($tag) . '@example.com';
        $user->password = $this->service(Passwords::class)->hash(self::PASSWORD);
        $user->isActive = $active;

        if ($role !== null) {
            $roleEntity = $em->getRepository(RoleEntity::class)->findOneBy(['name' => $role]);
            Assert::assertNotNull($roleEntity, 'The fixture role ' . $role . ' is missing.');
            $user->addRoleEntity($roleEntity);
        }

        $em->persist($user);
        $em->flush();
        $cleanup = $this->getModule(CleanupTestData::class);
        assert($cleanup instanceof CleanupTestData);
        $cleanup->trackCreatedEntity(UserEntity::class, $user->id);

        return $user;
    }

    /**
     * The page is refused with the code: in the test process (catchExceptions off, config/codeception/common.neon) the BadRequestException of
     * `$presenter->error()` comes out of the application itself.
     */
    public function seePageIsRefused(string $url, int $code) : void
    {
        $browser = $this->browser();

        try {
            $browser->amOnPage($url);
        } catch (BadRequestException $exception) {
            // InnerBrowser turns the following of redirects off for the request and back on only when the request returns
            $browser->startFollowingRedirects();
            Assert::assertSame($code, $exception->getCode(), $url . ': ' . $exception->getMessage());

            return;
        }

        Assert::fail($url . ' was not refused with ' . $code . '.');
    }

    /** a visitor is sent to the login page (Core/PresenterAccessService) */
    public function seeLoginIsRequired(string $url) : void
    {
        $browser = $this->browser();
        $browser->amOnPage($url);
        $browser->seeInCurrentUrl('/web.user.login/');
        $browser->seeElement('#frm-loginForm');
    }

    /**
     * A link of a mail the way a person uses it: the page is opened (a GET, which changes nothing) and the button of its form is pressed
     * (the POST that changes the state: activation, confirmation of a new e-mail).
     *
     * @param array<string, string> $values what the form asks for (the password of the activation)
     */
    public function pressLinkButton(string $url, string $formId, array $values = []) : void
    {
        $browser = $this->browser();
        $browser->amOnPage($url);
        $browser->submitForm($formId, $values);
    }

    /**
     * The entity again from the database: the EntityManager is shared with the application of the test, clear() forgets what the
     * requests left in it.
     *
     * @template T of object
     * @param class-string<T> $class
     * @return T|null
     */
    public function reload(string $class, mixed $id) : ?object
    {
        $em = $this->em();
        $em->clear();

        return $em->find($class, $id);
    }

    /**
     * A waiting reset link of the forgotten password: the secret is `$secret`, the database holds only its SHA-256 hash.
     */
    public function createPasswordRequest(UserEntity $user, string $secret) : UserPasswordRequestEntity
    {
        $request = new UserPasswordRequestEntity(new DateTimeImmutable());
        $request->user = $user;
        $request->forgetKeyHash = hash('sha256', $secret);
        $this->em()->persist($request);
        $this->em()->flush();

        return $request;
    }

    public function em() : EntityManagerDecorator
    {
        return $this->service(EntityManagerDecorator::class);
    }

    /**
     * The secret of the link in the newest mail to the address, as it was sent (the dev mailer writes every mail to a file,
     * the database keeps only the hash).
     */
    public function keyFromSentMail(string $email, string $parameter) : string
    {
        foreach ($this->mailFiles() as $file) {
            $content = (string) file_get_contents($file);

            if ($this->isAddressedTo($content, $email)
                && preg_match('~[?&](?:amp;)?' . $parameter . '=([0-9a-f]{64})~', $content, $match) === 1) {
                return $match[1];
            }
        }

        Assert::fail('No link was sent to ' . $email);
    }

    /**
     * The newest mail to the address as the dev mailer wrote it to a file (8 bit: the headers and the body are readable).
     */
    public function sentMail(string $to) : string
    {
        foreach ($this->mailFiles() as $file) {
            $content = (string) file_get_contents($file);

            if ($this->isAddressedTo($content, $to)) {
                return $content;
            }
        }

        Assert::fail('No mail was sent to ' . $to);
    }

    /**
     * The decoded subject of a mail (a subject with diacritics is an encoded word in the header).
     */
    public function mailSubject(string $mail) : string
    {
        return $this->mailHeader($mail, 'Subject');
    }

    /**
     * How many mails were sent to the address.
     */
    public function countSentMails(string $to) : int
    {
        $count = 0;

        foreach ($this->mailFiles() as $file) {
            if ($this->isAddressedTo((string) file_get_contents($file), $to)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * The address of a link in the newest mail to the address that contains the path (`/web.user.activation/`): the path and the query as the
     * browser asks for them, without the host of the mail (the address of the application as the e-mail names it is not the one the
     * browser of a test reaches; a mail sent in the process of a test, with no request, has no host at all: `http:/path`) and with the `&amp;` of the HTML part decoded.
     */
    public function linkInSentMail(string $to, string $path) : string
    {
        $mail = $this->sentMailWith($to, $path);
        $found = preg_match('~https?:(?://[^/\s"<>]*)?(' . preg_quote($path, '~') . '[^\s"<>]*)~', $mail, $match);
        Assert::assertSame(1, $found, 'The mail to ' . $to . ' has no link to ' . $path);

        return html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5);
    }

    /**
     * A decoded header of a mail (`To`, `Subject`: a name with diacritics is an encoded word), '' without it.
     */
    public function mailHeader(string $mail, string $name) : string
    {
        $headers = iconv_mime_decode_headers(explode("\r\n\r\n", $mail, 2)[0], 0, 'UTF-8');
        $value = is_array($headers) ? ($headers[$name] ?? '') : '';

        return is_string($value) ? $value : '';
    }

    /**
     * The secret of the link of a mail (the only 64 hex characters in it), '' without one.
     */
    public function mailSecret(string $mail) : string
    {
        preg_match('~[0-9a-f]{64}~', $mail, $match);

        return $match[0] ?? '';
    }

    /**
     * What a password reset link is worth, from what the facade did with it: Valid when the call went through, the state of the
     * exception otherwise (the facade throws, it does not return a verdict).
     *
     * @param callable(): mixed $call
     */
    public function linkStateOf(callable $call) : LinkState
    {
        try {
            $call();
        } catch (PasswordResetLinkException $exception) {
            return $exception->state;
        }

        return LinkState::Valid;
    }

    /**
     * The mail is addressed to the address itself (the address is not a tail of a longer one: `ab@x.cz` is not `b@x.cz`).
     */
    private function isAddressedTo(string $mail, string $address) : bool
    {
        return preg_match('~^To:[^\r\n]*(?<![\w.+-])' . preg_quote($address, '~') . '(?![\w.+-])~mi', $mail) === 1;
    }

    /**
     * The newest mail to the address that contains the text.
     */
    private function sentMailWith(string $to, string $text) : string
    {
        foreach ($this->mailFiles() as $file) {
            $content = (string) file_get_contents($file);

            if ($this->isAddressedTo($content, $to) && str_contains($content, $text)) {
                return $content;
            }
        }

        Assert::fail('No mail to ' . $to . ' contains ' . $text);
    }

    /**
     * The files of the sent mails, the newest first (BootstrapParameters: `mails` in the temp directory of the suite).
     *
     * @return list<string>
     */
    private function mailFiles() : array
    {
        $files = glob($this->mailDir . '/*');
        usort($files, static fn (string $a, string $b) : int => [(int) filemtime($b), $b] <=> [(int) filemtime($a), $a]);

        return $files;
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    private function service(string $class) : object
    {
        $service = $this->di()->grabService($class);
        assert($service instanceof $class);

        return $service;
    }

    private function di() : NetteDIModule
    {
        $di = $this->getModule(NetteDIModule::class);
        assert($di instanceof NetteDIModule);

        return $di;
    }

    private function browser() : NetteApplicationModule
    {
        $browser = $this->getModule(NetteApplicationModule::class);
        assert($browser instanceof NetteApplicationModule);

        return $browser;
    }
}
