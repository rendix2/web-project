<?php declare(strict_types=1);

namespace Tests\E2E;

use App\Model\Entity\FormAttemptEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordEntity;
use App\Model\Enum\FormAttemptType;
use App\Service\UserPasswordService;
use Codeception\Util\Locator;
use Nette\Security\Passwords;
use Tests\Support\E2ETester;

/**
 * Way 5: a signed in user changes the password. The current password is asked (5 wrong ones in 15 minutes block it), the new one is stored,
 * a mail tells about it and the old password signs in no more.
 */
class ChangePasswordCest
{
    private const string NEW_PASSWORD = 'Qwertzui5678!w';

    public function wrongCurrentPasswordBlocksAfterFiveTries(E2ETester $I) : void
    {
        $user = $I->createUser('e2epwblock');
        $hash = $user->password;

        $I->signInInBrowser($user->username, E2ETester::PASSWORD);
        $I->amOnPage('/web.user.change-password/');

        for ($try = 1; $try <= 5; $try++) {
            $this->submit($I, 'Wrong' . $try . '-password!', self::NEW_PASSWORD);
            $I->waitUntil(fn () : bool => $this->wrongAttempts($I, $user->email) === $try, 'wrong attempt number ' . $try . ' is recorded');
            $I->waitForMessage('Současné heslo nesouhlasí');
        }

        // the sixth try is blocked even with the RIGHT password: the limit counts per account
        $this->submit($I, E2ETester::PASSWORD, self::NEW_PASSWORD);
        $I->waitForMessage('Příliš mnoho nesprávných pokusů. Zkuste to znovu za 15 minut.');

        $kept = $I->reload(UserEntity::class, $user->id);
        $I->assertNotNull($kept);
        $I->assertSame($hash, $kept->password);
        $I->assertSame(5, $this->wrongAttempts($I, $user->email));
        $I->assertSame(0, $I->countSentMails($user->email));
    }

    public function userChangesThePasswordAndIsTold(E2ETester $I) : void
    {
        $user = $I->createUser('e2epwchange');
        $other = $I->createUser('e2epwother');
        $passwords = $I->grabService(Passwords::class);
        $otherHash = $other->password;
        $historyBefore = count($I->em()->getRepository(UserPasswordEntity::class)->findBy(['user' => $user->id]));

        $I->signInInBrowser($user->username, E2ETester::PASSWORD);
        $I->amOnPage('/web.user.change-password/');
        $this->submit($I, E2ETester::PASSWORD, self::NEW_PASSWORD);
        $I->waitForMessage('Heslo bylo změněno. Na ostatních zařízeních jste odhlášeni.');

        $changed = $I->reload(UserEntity::class, $user->id);
        $I->assertNotNull($changed);
        $I->assertTrue($passwords->verify(self::NEW_PASSWORD, $changed->password));
        $I->assertFalse($passwords->verify(E2ETester::PASSWORD, $changed->password));
        $untouched = $I->reload(UserEntity::class, $other->id);
        $I->assertNotNull($untouched);
        $I->assertSame($otherHash, $untouched->password);

        // the history has one more row, ONE mail went to the user and none to the other one
        $I->assertCount($historyBefore + 1, $I->em()->getRepository(UserPasswordEntity::class)->findBy(['user' => $user->id]));
        $I->assertSame(1, $I->countSentMails($user->email));
        $I->assertSame('Heslo k účtu bylo změněno', $I->mailSubject($I->sentMail($user->email)));
        $I->assertSame(0, $I->countSentMails($other->email));

        // a correct current password cleared the wrong tries; the old password is dead, the new one signs in
        $I->assertSame(0, $this->wrongAttempts($I, $user->email));
        $I->signOutInBrowser();
        $I->sendLoginForm($user->username, E2ETester::PASSWORD);
        $I->waitForMessage('Nesprávné uživatelské jméno nebo heslo.');
        $I->signInInBrowser($user->username, self::NEW_PASSWORD);
    }

    public function aUsedPasswordIsRefused(E2ETester $I) : void
    {
        $user = $I->createUser('e2epwused');

        // an account made by a form has its first password in the history (createUser() does not): the same way here
        $I->grabService(UserPasswordService::class)->apply($user, E2ETester::PASSWORD);
        $I->em()->flush();
        $hash = $user->password;
        $I->assertCount(1, $I->em()->getRepository(UserPasswordEntity::class)->findBy(['user' => $user->id]));

        $I->signInInBrowser($user->username, E2ETester::PASSWORD);
        $I->amOnPage('/web.user.change-password/');
        $this->submit($I, E2ETester::PASSWORD, E2ETester::PASSWORD);
        $I->waitForMessage('Heslo už bylo použito, použijte jiné');

        $kept = $I->reload(UserEntity::class, $user->id);
        $I->assertNotNull($kept);
        $I->assertSame($hash, $kept->password);
        $I->assertSame(0, $I->countSentMails($user->email));
    }

    private function submit(E2ETester $I, string $current, string $new) : void
    {
        $I->fillField('currentPassword', $current);
        $I->fillField('password', $new);
        $I->fillField('password2', $new);
        $I->click(Locator::find('button', ['name' => 'send']));
    }

    private function wrongAttempts(E2ETester $I, string $email) : int
    {
        $I->em()->clear();

        return count(
            $I->em()
                ->getRepository(FormAttemptEntity::class)
                ->findBy(
                    [
                        'type' => FormAttemptType::CurrentPassword,
                        'email' => $email,
                    ],
                ),
        );
    }
}
