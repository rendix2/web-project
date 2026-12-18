<?php declare(strict_types=1);

namespace Tests\E2E;

use App\Model\Entity\UserEntity;
use App\Model\Entity\UserLoginAttemptEntity;
use Codeception\Util\Locator;
use Tests\Support\E2ETester;

/**
 * Way 10: a user deletes the own account: the password is asked, the account and its data go, nobody else is touched and the account signs
 * in no more. (The refusal for the last administrator is pinned without a browser: the dev database has one administrator only and a
 * mistake here would delete it.)
 */
class DeleteAccountCest
{
    /** @var list<string> the user names this test deleted */
    private array $deleted;

    public function _before(E2ETester $I) : void
    {
        $this->deleted = [];
    }

    public function _after(E2ETester $I) : void
    {
        if ($this->deleted === []) {
            return;
        }

        // the failed sign in with a deleted account is recorded by the user name; CleanupTestData cleans the names of the users that still
        // exist, and 5 attempts left behind block the sign in of the whole IP for 15 minutes
        $I->em()
            ->createQueryBuilder()
            ->delete(UserLoginAttemptEntity::class, '_attempt')
            ->where('_attempt.username IN (:names)')
            ->setParameter('names', $this->deleted)
            ->getQuery()
            ->execute();
    }

    public function aWrongPasswordKeepsTheAccount(E2ETester $I) : void
    {
        $user = $I->createUser('e2ekeep');

        $I->signInInBrowser($user->username, E2ETester::PASSWORD);
        $I->amOnPage('/web.user.delete-account/');
        $I->fillField('currentPassword', 'Not-the-password1!');
        $I->checkOption('confirm');
        $I->click(Locator::find('button', ['name' => 'delete']));
        $I->waitForMessage('Heslo není správné.');

        $I->assertNotNull($I->reload(UserEntity::class, $user->id));
    }

    public function theAccountIsDeleted(E2ETester $I) : void
    {
        $user = $I->createUser('e2edelete');
        $other = $I->createUser('e2edeleteother');
        $id = $user->id;
        $username = $user->username;
        $this->deleted[] = mb_strtolower($username);

        $I->signInInBrowser($username, E2ETester::PASSWORD);
        $I->amOnPage('/web.user.delete-account/');
        $I->fillField('currentPassword', E2ETester::PASSWORD);
        $I->checkOption('confirm');
        $I->click(Locator::find('button', ['name' => 'delete']));
        $I->waitForMessage('Váš účet byl smazán.');

        $I->assertNull($I->reload(UserEntity::class, $id));
        $I->assertNotNull($I->reload(UserEntity::class, $other->id));

        // nobody signs in with it any more, the answer is the one of an unknown account
        $I->sendLoginForm($username, E2ETester::PASSWORD);
        $I->waitForMessage('Nesprávné uživatelské jméno nebo heslo.');
    }

    public function theConfirmationIsRequired(E2ETester $I) : void
    {
        $user = $I->createUser('e2econfirm');

        $I->signInInBrowser($user->username, E2ETester::PASSWORD);
        $I->amOnPage('/web.user.delete-account/');
        $I->fillField('currentPassword', E2ETester::PASSWORD);
        $I->click(Locator::find('button', ['name' => 'delete']));
        $I->waitForMessage('Potvrďte zrušení účtu.');

        $I->assertNotNull($I->reload(UserEntity::class, $user->id));
    }
}
