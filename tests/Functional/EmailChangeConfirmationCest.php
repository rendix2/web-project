<?php declare(strict_types=1);

namespace Tests\Functional;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\MailEntity;
use App\Model\Entity\UserEmailChangeRequestEntity;
use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\MailType;
use Codeception\Attribute\Group;
use Codeception\Util\Locator;
use DateTimeImmutable;
use Nette\Security\Passwords;
use Tests\Support\Data\DefaultLanguage;
use Tests\Support\FunctionalTester;

/**
 * Changing the e-mail of an account: the new address is NOT saved by the form. It gets a confirmation link (the token is only hashed
 * in the database), the old address gets a warning, and the e-mail changes when the link of the NEW address is opened. Without that
 * anybody who holds a session (or a stolen password) could redirect the password reset of the account to his own mailbox.
 */
// serial (`make test-parallel`): reads rows another shard writes meanwhile
#[Group('serial')]
class EmailChangeConfirmationCest
{
    private const string PASSWORD = 'Abcdefgh1234!x';

    /** @var list<string> */
    private array $newEmails;

    public function _before(FunctionalTester $I) : void
    {
        $this->newEmails = [];
    }

    public function _after(FunctionalTester $I) : void
    {
        $em = $this->em($I);
        $em->clear();

        foreach ($this->newEmails as $email) {
            $em->createQuery('DELETE FROM ' . MailEntity::class . ' m WHERE m.emailTo = :e')->setParameter('e', $email)->execute();
            $em->createQuery('DELETE FROM ' . UserEmailEntity::class . ' e WHERE e.email = :e')->setParameter('e', $email)->execute();
        }
    }

    public function theFormDoesNotChangeTheEmailButSendsTheConfirmationAndTheWarning(FunctionalTester $I) : void
    {
        $user = $this->createUserAndLogin($I, 'ecform');
        $newEmail = $this->newEmail($user);

        $this->submitChange($I, $newEmail, self::PASSWORD);

        $I->seeResponseCodeIs(200);
        $I->dontSeeInSource('id="tracy-bs"');

        $I->assertSame($user->email, $this->reload($I, $user)->email, 'The form changed the e-mail without a confirmation.');

        $request = $this->request($I, $user);
        $I->assertNotNull($request, 'No change request was created.');
        $I->assertSame($newEmail, $request->newEmail);

        $toNew = $this->mailTo($I, $newEmail);
        $I->assertNotNull($toNew, 'The confirmation was not sent to the NEW address.');
        $I->assertSame(MailType::EmailChangeConfirm, $toNew->type);
        $I->assertMatchesRegularExpression(
            '~web\.user\.confirm-email/\?userId=' . $user->id . '&(?:amp;)?key=[0-9a-f]{64}~',
            $this->sentMail($newEmail),
            'The mail that was sent holds no link.'
        );

        $toOld = $this->mailTo($I, $user->email);
        $I->assertNotNull($toOld, 'The OLD address was not warned.');
        $I->assertSame(MailType::EmailChangeRequested, $toOld->type);
        $warning = $this->sentMail($user->email);
        $I->assertStringContainsString($newEmail, $warning);
        $I->assertStringNotContainsString('confirm-email', $warning, 'The warning to the old address must not hold the confirmation link.');
    }

    public function theTokenIsStoredOnlyAsHash(FunctionalTester $I) : void
    {
        $user = $this->createUserAndLogin($I, 'echash');
        $newEmail = $this->newEmail($user);

        $this->submitChange($I, $newEmail, self::PASSWORD);

        $key = $this->keyFromMail($I, $newEmail);
        $request = $this->request($I, $user);
        $I->assertNotNull($request);
        $I->assertNotSame($key, $request->tokenHash);
        $I->assertSame(hash('sha256', $key), $request->tokenHash);
    }

    public function theLinkOfTheNewAddressChangesTheEmail(FunctionalTester $I) : void
    {
        $user = $this->createUserAndLogin($I, 'ecconfirm');
        $oldEmail = $user->email;
        $newEmail = $this->newEmail($user);

        $this->submitChange($I, $newEmail, self::PASSWORD);
        $key = $this->keyFromMail($I, $newEmail);

        // a mail scanner opens every link: that alone changes nothing
        $I->amOnPage('/web.user.confirm-email/?userId=' . $user->id . '&key=' . $key);
        $I->seeResponseCodeIs(200);
        $I->seeElement(Locator::find('form', ['id' => 'frm-confirmForm']));
        $I->assertSame($oldEmail, $this->reload($I, $user)->email, 'Opening the link changed the e-mail.');
        $I->assertNotNull($this->request($I, $user), 'Opening the link used the request.');

        $I->submitForm(Locator::find('form', ['id' => 'frm-confirmForm']), []);
        $I->seeResponseCodeIs(200);
        $I->dontSeeInSource('id="tracy-bs"');

        $I->assertSame($newEmail, $this->reload($I, $user)->email);
        $I->assertNull($this->request($I, $user), 'The used request stayed.');
        $I->assertSame(
            1,
            $this->em($I)
                ->getRepository(UserEmailEntity::class)
                ->count(
                    [
                        'user' => $user->id,
                        'email' => $newEmail,
                    ],
                ),
            'The new e-mail is not in the history.'
        );

        // the old address is told that it happened
        $I->assertCount(2, $this->mailsTo($I, $oldEmail), 'The old address was not told that the e-mail changed.');

        // the link works once
        $I->amOnPage('/web.user.confirm-email/?userId=' . $user->id . '&key=' . $key);
        $I->submitForm(Locator::find('form', ['id' => 'frm-confirmForm']), []);
        $I->assertSame($newEmail, $this->reload($I, $user)->email);
    }

    public function aWrongOrExpiredKeyChangesNothing(FunctionalTester $I) : void
    {
        $user = $this->createUserAndLogin($I, 'ecwrong');
        $newEmail = $this->newEmail($user);

        $this->submitChange($I, $newEmail, self::PASSWORD);
        $key = $this->keyFromMail($I, $newEmail);

        $I->amOnPage('/web.user.confirm-email/?userId=' . $user->id . '&key=' . str_repeat('0', 64));
        $I->submitForm(Locator::find('form', ['id' => 'frm-confirmForm']), []);
        $I->dontSeeInSource('id="tracy-bs"');
        $I->assertSame($user->email, $this->reload($I, $user)->email);

        $request = $this->request($I, $user);
        $I->assertNotNull($request);
        $request->validUntil = new DateTimeImmutable('-1 minute');
        $this->em($I)->flush();

        $I->amOnPage('/web.user.confirm-email/?userId=' . $user->id . '&key=' . $key);
        $I->submitForm(Locator::find('form', ['id' => 'frm-confirmForm']), []);
        $I->dontSeeInSource('id="tracy-bs"');
        $I->assertSame($user->email, $this->reload($I, $user)->email, 'An expired link changed the e-mail.');
    }

    public function anAddressThatWasTakenInTheMeantimeIsRefused(FunctionalTester $I) : void
    {
        $user = $this->createUserAndLogin($I, 'ectaken');
        $newEmail = $this->newEmail($user);

        $this->submitChange($I, $newEmail, self::PASSWORD);
        $key = $this->keyFromMail($I, $newEmail);

        // somebody registers with it before the link is opened
        $other = $this->createUser($I, 'ectakenother');
        $this->em($I)
            ->createQuery('UPDATE ' . UserEntity::class . ' u SET u.email = :e WHERE u.id = :id')
            ->setParameter('e', $newEmail)
            ->setParameter(
                'id',
                $other->id
            )
            ->execute();

        $I->amOnPage('/web.user.confirm-email/?userId=' . $user->id . '&key=' . $key);
        $I->submitForm(Locator::find('form', ['id' => 'frm-confirmForm']), []);
        $I->dontSeeInSource('id="tracy-bs"');

        $I->assertSame($user->email, $this->reload($I, $user)->email);
    }

    public function theCurrentAddressCancelsTheRequestByItsLink(FunctionalTester $I) : void
    {
        $user = $this->createUserAndLogin($I, 'eccancel');
        $newEmail = $this->newEmail($user);

        $this->submitChange($I, $newEmail, self::PASSWORD);
        $key = $this->keyFromMail($I, $newEmail);
        $I->assertSame(
            1,
            preg_match('~cancel-email-change/\?userId=' . $user->id . '&(?:amp;)?key=([0-9a-f]{64})~', $this->sentMail($user->email), $m),
            'The warning has no cancel link.'
        );
        $url = '/web.user.cancel-email-change/?userId=' . $user->id . '&key=' . ($m[1] ?? '');

        // a mail scanner opens every link: that alone cancels nothing
        $I->amOnPage($url);
        $I->seeResponseCodeIs(200);
        $I->assertNotNull($this->request($I, $user), 'Opening the link cancelled the request.');

        $I->amOnPage($url);
        $I->submitForm(Locator::find('form', ['id' => 'frm-cancelForm']), []);
        $I->assertNull($this->request($I, $user), 'The button did not cancel the request.');

        $I->amOnPage('/web.user.confirm-email/?userId=' . $user->id . '&key=' . $key);
        $I->submitForm(Locator::find('form', ['id' => 'frm-confirmForm']), []);
        $I->assertSame($user->email, $this->reload($I, $user)->email, 'The cancelled request changed the e-mail.');
    }

    public function aNewRequestReplacesThePreviousOne(FunctionalTester $I) : void
    {
        $user = $this->createUserAndLogin($I, 'ecreplace');
        $first = $this->newEmail($user, 'first');
        $second = $this->newEmail($user, 'second');

        $this->submitChange($I, $first, self::PASSWORD);
        $firstKey = $this->keyFromMail($I, $first);
        $this->submitChange($I, $second, self::PASSWORD);

        $I->assertSame(1, $this->em($I)->getRepository(UserEmailChangeRequestEntity::class)->count(['user' => $user->id]));

        $I->amOnPage('/web.user.confirm-email/?userId=' . $user->id . '&key=' . $firstKey);
        $I->submitForm(Locator::find('form', ['id' => 'frm-confirmForm']), []);
        $I->assertSame($user->email, $this->reload($I, $user)->email, 'The link of the replaced request still works.');
    }

    public function wrongPasswordDoesNotCreateRequest(FunctionalTester $I) : void
    {
        $user = $this->createUserAndLogin($I, 'ecpass');
        $newEmail = $this->newEmail($user);

        $this->submitChange($I, $newEmail, 'definitely-wrong-Password-1');

        $I->assertNull($this->request($I, $user));
        $I->assertNull($this->mailTo($I, $newEmail));
    }

    public function anAddressOfAnotherAccountIsRefused(FunctionalTester $I) : void
    {
        $user = $this->createUserAndLogin($I, 'ecdup');
        $other = $this->createUser($I, 'ecdupother');

        $this->submitChange($I, strtoupper($other->email), self::PASSWORD);

        $I->assertNull($this->request($I, $user), 'A request for an address that belongs to another account was created.');
    }

    public function theOwnAddressInAnotherCaseOrWithSpacesIsTheSameAddress(FunctionalTester $I) : void
    {
        $user = $this->createUserAndLogin($I, 'ecsame');

        $variants = [strtoupper($user->email), ' ' . $user->email . ' '];

        foreach ($variants as $variant) {
            $this->submitChange($I, $variant, self::PASSWORD);

            $I->see('Tento e-mail už váš účet používá.');
            $I->assertNull($this->request($I, $user), 'A request for the own address "' . $variant . '" was created.');
            $I->assertNull($this->mailTo($I, $user->email), 'A mail went to the own address.');
        }
    }

    private function submitChange(FunctionalTester $I, string $email, string $password) : void
    {
        $I->amOnPage('/web.user.change-email/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-changeEmailForm']),
            [
                'currentPassword' => $password,
                'email' => $email,
            ],
        );
    }

    private function newEmail(UserEntity $user, string $suffix = 'new') : string
    {
        $email = $suffix . '.' . strtolower($user->username) . '@example.com';
        $this->newEmails[] = $email;

        return $email;
    }

    private function request(FunctionalTester $I, UserEntity $user) : ?UserEmailChangeRequestEntity
    {
        $em = $this->em($I);
        $em->clear();

        return $em->getRepository(UserEmailChangeRequestEntity::class)->findOneBy(['user' => $user->id]);
    }

    private function reload(FunctionalTester $I, UserEntity $user) : UserEntity
    {
        $em = $this->em($I);
        $em->clear();
        $fresh = $em->find(UserEntity::class, $user->id);
        $I->assertNotNull($fresh);

        return $fresh;
    }

    private function mailTo(FunctionalTester $I, string $email) : ?MailEntity
    {
        $mails = $this->mailsTo($I, $email);

        return $mails === [] ? null : $mails[count($mails) - 1];
    }

    /**
     * @return list<MailEntity>
     */
    private function mailsTo(FunctionalTester $I, string $email) : array
    {
        $em = $this->em($I);
        $em->clear();

        return $em->getRepository(MailEntity::class)->findBy(['emailTo' => $email], ['id' => 'ASC']);
    }

    private function keyFromMail(FunctionalTester $I, string $email) : string
    {
        $I->assertSame(1, preg_match('~key=([0-9a-f]{64})~', $this->sentMail($email), $m), 'No confirmation link was sent to ' . $email);

        return $m[1] ?? '';
    }

    /**
     * The newest mail to the address as it was sent (the dev mailer writes every mail to a file; the log table holds no token).
     */
    private function sentMail(string $email) : string
    {
        $files = glob(dirname(__DIR__, 2) . '/temp/web-test/mails/*');
        usort(
            $files,
            static function (string $a, string $b) : int {
                $byTime = (int) filemtime($b) <=> (int) filemtime($a);

                return $byTime !== 0 ? $byTime : strcmp($b, $a);
            },
        );

        foreach ($files as $file) {
            $content = (string) file_get_contents($file);

            if (preg_match('~^To:[^\r\n]*' . preg_quote($email, '~') . '~mi', $content) === 1) {
                return $content;
            }
        }

        return '';
    }

    private function createUserAndLogin(FunctionalTester $I, string $label) : UserEntity
    {
        $user = $this->createUser($I, $label);

        $I->amOnPage('/web.user.login/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-loginForm']),
            [
                'username' => $user->username,
                'password' => self::PASSWORD,
            ],
        );
        $I->seeResponseCodeIs(200);

        return $user;
    }

    private function createUser(FunctionalTester $I, string $label) : UserEntity
    {
        $tag = $label . random_int(100000, 999999);
        /** @var Passwords $passwords */
        $passwords = $I->grabService(Passwords::class);
        $em = $this->em($I);

        $user = new UserEntity(new DateTimeImmutable());
        $user->language = new DefaultLanguage()->of($em);
        $user->name = 'Mail';
        $user->surname = 'Change';
        $user->username = $tag;
        $user->email = strtolower($tag) . '@example.com';
        $user->password = $passwords->hash(self::PASSWORD);
        $user->isActive = true;

        $em->persist($user);
        $em->flush();
        $I->trackCreatedEntity(UserEntity::class, $user->id);

        return $user;
    }

    private function em(FunctionalTester $I) : EntityManagerDecorator
    {
        /** @var EntityManagerDecorator $em */
        $em = $I->grabService(EntityManagerDecorator::class);

        return $em;
    }
}
