<?php declare(strict_types=1);

namespace Tests\E2E;

use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordRequestEntity;
use Codeception\Util\Locator;
use Nette\Security\Passwords;
use Tests\Support\E2ETester;

/**
 * Way 2: a user forgets the password, asks for a new one, opens the link from the mail, sets it, signs in with it; the old password is
 * refused and the link is gone.
 */
class PasswordResetCest
{
    private const string NEW_PASSWORD = 'Zyxwvuts9876!q';

    public function userSetsNewPasswordFromTheLink(E2ETester $I) : void
    {
        $user = $I->createUser('e2ereset');
        $other = $I->createUser('e2eother');
        $passwords = $I->grabService(Passwords::class);
        $oldHash = $user->password;
        $otherHash = $other->password;

        $I->amOnPage('/web.user.forget-password.request/');
        $I->fillField('email', $user->email);
        $I->click(Locator::find('button', ['name' => 'request']));
        $I->waitForMessage('byl na něj odeslán odkaz pro obnovení hesla.');

        // ONE waiting request of this user, ONE mail with its link
        $I->assertCount(1, $I->em()->getRepository(UserPasswordRequestEntity::class)->findBy(['user' => $user->id]));
        $I->assertSame(1, $I->countSentMails($user->email));
        $link = $I->linkInSentMail($user->email, '/web.user.forget-password.change/');
        $I->assertMatchesRegularExpression('~^/web\.user\.forget-password\.change/\?userId=' . $user->id . '&forgetKey=[0-9a-f]{64}$~', $link);

        $I->amOnPage($link);
        $I->fillField('password', self::NEW_PASSWORD);
        $I->fillField('password2', self::NEW_PASSWORD);
        $I->click(Locator::find('button', ['name' => 'send']));
        $I->waitForMessage('Heslo bylo změněno.');

        // the new password is stored, the old one is not, another user's password did not move; the link is used up
        $changed = $I->reload(UserEntity::class, $user->id);
        $I->assertNotNull($changed);
        $I->assertTrue($passwords->verify(self::NEW_PASSWORD, $changed->password));
        $I->assertFalse($passwords->verify(E2ETester::PASSWORD, $changed->password));
        $I->assertNotSame($oldHash, $changed->password);
        $untouched = $I->reload(UserEntity::class, $other->id);
        $I->assertNotNull($untouched);
        $I->assertSame($otherHash, $untouched->password);
        $I->assertSame([], $I->em()->getRepository(UserPasswordRequestEntity::class)->findBy(['user' => $user->id]));

        // the request mail and the notice that the password was changed
        $I->assertSame(2, $I->countSentMails($user->email));
        $I->assertSame(0, $I->countSentMails($other->email));

        // the old password is refused, the new one signs in
        $I->sendLoginForm($user->username, E2ETester::PASSWORD);
        $I->waitForMessage('Nesprávné uživatelské jméno nebo heslo.');
        $I->signInInBrowser($user->username, self::NEW_PASSWORD);

        // the used link shows no form any more
        $I->amOnPage($link);
        $I->dontSeeElement(Locator::find('form', ['id' => 'frm-changePasswordForm']));
    }
}
