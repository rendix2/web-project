<?php declare(strict_types=1);

namespace Tests\Regression\Account;

use App\Model\Entity\FormAttemptEntity;
use App\Model\Entity\MailEntity;
use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserLoginAttemptEntity;
use App\Model\Entity\UserPasswordRequestAttemptEntity;
use App\Model\Enum\FormAttemptType;
use App\Model\Enum\MailType;
use App\Model\Facade\AccountDeletionFacade;
use App\Service\FormAttemptService;
use App\Service\MailLogService;
use DateTimeImmutable;
use Tests\Support\RegressionTester;

/**
 * An administrator deleting an account in the list leaves nothing about it behind, as the owner deleting his own account does.
 *
 * Symptom: the rows that name the account by its e-mail or user name (the log of the sent mails, the attempts of the public forms, of the
 * password requests and of the sign in) stayed in the database after the delete in the grid.
 * Cause: the delete action of the grid called `remove()` on the entity; only `AccountDeletionFacade` (the own account) removes the rows that
 * have no foreign key to the account.
 * Fix: the grid asks the one facade that deletes an account.
 * Found: 2026-12-18 reading the grids for domain logic of their own.
 * Fails without the fix: every count below is 1 instead of 0 (and the rows of another address stay in both cases).
 */
class AdminDeletingAnAccountForgetsItsTracesCest
{
    public function theRowsOfTheDeletedAccountAreGoneAndThoseOfAnotherStay(RegressionTester $I) : void
    {
        $user = $I->createUser('deltraces');
        $other = $I->createUser('deltracesother');
        $userId = $user->id;
        $email = $user->email;
        $username = $user->username;
        $uuid = (string) $user->uuid;

        $this->addTraces($I, $email, $username);
        $this->addTraces($I, $other->email, $other->username);

        try {
            $I->loginAsAdmin();
            $I->amOnPage(
                '/admin.user.list/?' . http_build_query(
                    [
                        'grid-__id' => $uuid,
                        'grid-__key' => 'delete',
                        'do' => 'grid-actionCallback',
                    ],
                ),
            );
            $I->seeResponseCodeIs(200);

            $I->assertNull($I->reload(UserEntity::class, $userId), 'The account was not deleted.');
            $I->assertSame(
                [
                    'mail' => 0,
                    'form attempt' => 0,
                    'password request attempt' => 0,
                    'login attempt' => 0,
                ],
                $this->counts($I, $email, $username),
                'Traces of the deleted account are left.',
            );
            $I->assertSame(
                [
                    'mail' => 1,
                    'form attempt' => 1,
                    'password request attempt' => 1,
                    'login attempt' => 1,
                ],
                $this->counts($I, $other->email, $other->username),
                'The rows of another account were deleted.',
            );
        } finally {
            $this->wipe($I, [$email, $other->email], [$username, $other->username]);
        }
    }

    /**
     * Symptom: deleting an account took the rows of another one that uses an address the deleted account had before.
     * Cause: every address of the history was deleted, also one that belongs to somebody else now.
     * Fix: an address of another account is left alone.
     * Found: 2026-12-25 reading the facade.
     */
    public function anOldAddressThatAnotherAccountUsesNowKeepsItsRows(RegressionTester $I) : void
    {
        $user = $I->createUser('delold');
        $other = $I->createUser('deloldother');
        $old = new UserEmailEntity(new DateTimeImmutable());
        $old->user = $user;
        $old->email = $other->email;
        $user->addUserEmailEntity($old);
        $I->em()->persist($old);
        $this->addTraces($I, $other->email, $other->username);

        try {
            $I->grabService(AccountDeletionFacade::class)->delete($user);

            $I->assertSame(
                [
                    'mail' => 1,
                    'form attempt' => 1,
                    'password request attempt' => 1,
                    'login attempt' => 1,
                ],
                $this->counts($I, $other->email, $other->username),
            );
        } finally {
            $this->wipe($I, [$other->email], [$other->username]);
        }
    }

    private function addTraces(RegressionTester $I, string $email, string $username) : void
    {
        $I->grabService(MailLogService::class)->log($email, MailType::PasswordChanged, 'Subject');
        $I->grabService(FormAttemptService::class)->log(FormAttemptType::Registration, $email, '127.0.0.1');

        $passwordAttempt = new UserPasswordRequestAttemptEntity(new DateTimeImmutable());
        $passwordAttempt->email = $email;
        $passwordAttempt->ipAddress = '127.0.0.1';
        $I->em()->persist($passwordAttempt);

        $loginAttempt = new UserLoginAttemptEntity(new DateTimeImmutable());
        $loginAttempt->username = $username;
        $loginAttempt->ipAddress = '127.0.0.1';
        $loginAttempt->userAgent = null;
        $loginAttempt->countryCode = null;
        $I->em()->persist($loginAttempt);

        $I->em()->flush();
    }

    /**
     * @return array<string, int>
     */
    private function counts(RegressionTester $I, string $email, string $username) : array
    {
        $I->em()->clear();

        return [
            'mail' => $I->em()->getRepository(MailEntity::class)->count(['emailTo' => $email]),
            'form attempt' => $I->em()->getRepository(FormAttemptEntity::class)->count(['email' => $email]),
            'password request attempt' => $I->em()->getRepository(UserPasswordRequestAttemptEntity::class)->count(['email' => $email]),
            'login attempt' => $I->em()->getRepository(UserLoginAttemptEntity::class)->count(['username' => $username]),
        ];
    }

    /**
     * The rows of the test are removed whatever the result was: nothing in the cleanup of the suite knows them.
     *
     * @param list<string> $emails
     * @param list<string> $usernames
     */
    private function wipe(RegressionTester $I, array $emails, array $usernames) : void
    {
        $I->em()->clear();

        foreach ($emails as $email) {
            foreach ($I->em()->getRepository(MailEntity::class)->findBy(['emailTo' => $email]) as $row) {
                $I->em()->remove($row);
            }

            foreach ($I->em()->getRepository(FormAttemptEntity::class)->findBy(['email' => $email]) as $row) {
                $I->em()->remove($row);
            }

            foreach ($I->em()->getRepository(UserPasswordRequestAttemptEntity::class)->findBy(['email' => $email]) as $row) {
                $I->em()->remove($row);
            }
        }

        foreach ($usernames as $username) {
            foreach ($I->em()->getRepository(UserLoginAttemptEntity::class)->findBy(['username' => $username]) as $row) {
                $I->em()->remove($row);
            }
        }

        $I->em()->flush();
    }
}
