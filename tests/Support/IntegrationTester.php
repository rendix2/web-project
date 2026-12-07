<?php declare(strict_types=1);

namespace Tests\Support;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use Codeception\Actor;
use Nette\Application\BadRequestException;
use Nette\Security\Passwords;
use PHPUnit\Framework\Assert;

/**
 * Inherited Methods
 *
 * @method void wantTo($text)
 * @method void wantToTest($text)
 * @method void execute($callable)
 * @method void expectTo($prediction)
 * @method void expect($prediction)
 * @method void amGoingTo($argumentation)
 * @method void am($role)
 * @method void lookForwardTo($achieveValue)
 * @method void comment($description)
 * @method void pause($vars = [])
 * @SuppressWarnings(PHPMD)
 */
class IntegrationTester extends Actor
{
    use _generated\IntegrationTesterActions;

    /** the password of the users made by createUser() */
    public const string PASSWORD = 'Abcdefgh1234!x';

    /**
     * The fixture admin TestUsername logs in (the login form of the application, in the test process).
     */
    public function loginAsAdmin() : void
    {
        $this->login('TestUsername', 'secret');
    }

    public function login(string $username, string $password) : void
    {
        $this->amOnPage('/web.user.login/');
        $this->submitForm('#frm-loginForm', ['username' => $username, 'password' => $password]);
        $this->seeResponseCodeIs(200);
        $this->see('Úspěšně přihlášen');
    }

    /**
     * An account for the test (password PASSWORD, removed after the test by CleanupTestData), optionally with a fixture role.
     */
    public function createUser(string $label, bool $active = true, ?string $role = null) : UserEntity
    {
        $em = $this->em();
        $tag = $label . random_int(100000, 999999);

        $user = new UserEntity();
        $user->name = 'In';
        $user->surname = 'Process';
        $user->username = $tag;
        $user->email = strtolower($tag) . '@example.com';
        $user->password = $this->grabService(Passwords::class)->hash(self::PASSWORD);
        $user->isActive = $active;

        if ($role !== null) {
            $roleEntity = $em->getRepository(RoleEntity::class)->findOneBy(['name' => $role]);
            $this->assertNotNull($roleEntity, 'The fixture role ' . $role . ' is missing.');
            $user->addRoleEntity($roleEntity);
        }

        $em->persist($user);
        $em->flush();
        $this->trackCreatedEntity(UserEntity::class, $user->id);

        return $user;
    }

    /**
     * The page is refused with the code: in the test process (catchExceptions off, config/codeception/common.neon) the BadRequestException of
     * `$presenter->error()` comes out of the application itself.
     */
    public function seePageIsRefused(string $url, int $code) : void
    {
        try {
            $this->amOnPage($url);
        } catch (BadRequestException $exception) {
            // InnerBrowser turns the following of redirects off for the request and back on only when the request returns
            $this->startFollowingRedirects();
            $this->assertSame($code, $exception->getCode(), $url . ': ' . $exception->getMessage());

            return;
        }

        $this->fail($url . ' was not refused with ' . $code . '.');
    }

    /** a visitor is sent to the login page (Core/PresenterAccessService) */
    public function seeLoginIsRequired(string $url) : void
    {
        $this->amOnPage($url);
        $this->seeInCurrentUrl('/web.user.login/');
        $this->seeElement('#frm-loginForm');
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

    public function em() : EntityManagerDecorator
    {
        return $this->grabService(EntityManagerDecorator::class);
    }

    /**
     * The secret of the link in the newest mail to the address, as it was sent (the dev mailer writes every mail to a file,
     * the database keeps only the hash).
     */
    public function keyFromSentMail(string $email, string $parameter) : string
    {
        // BootstrapParameters: `mails` in the temp directory of the suite (tests/Integration.suite.yml)
        $files = glob(dirname(__DIR__, 2) . '/temp/codeception/integration/mails/*');
        usort($files, static fn (string $a, string $b) : int => [filemtime($b), $b] <=> [filemtime($a), $a]);

        foreach ($files as $file) {
            $content = (string) file_get_contents($file);

            if (preg_match('~^To:[^\r\n]*' . preg_quote($email, '~') . '~mi', $content) === 1
                && preg_match('~[?&](?:amp;)?' . $parameter . '=([0-9a-f]{64})~', $content, $match) === 1) {
                return $match[1];
            }
        }

        Assert::fail('No link was sent to ' . $email);
    }
}
