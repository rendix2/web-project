<?php declare(strict_types=1);

namespace Tests\Regression\Account;

use App\Model\Entity\UserEmailChangeRequestEntity;
use App\Model\Entity\UserEntity;
use Codeception\Util\Locator;
use Nette\Security\Passwords;
use Tests\Support\RegressionTester;

/**
 * Symptom: an account whose password is shorter than 8 characters (made before the rule, or leaked since) could change neither
 * the password nor the e-mail: the form refused the CURRENT password.
 * Cause: the field of the current password was the control of a NEW password, with its length, characters and pwned rules.
 * Fix: the current password is only required and compared with the account.
 * Found: 2026-12-24
 * Fails without the fix: the password stays and no request of an e-mail change is made.
 */
class AWeakCurrentPasswordCanStillBeChangedCest
{
    private const string WEAK = 'secret';

    public function passwordIsChanged(RegressionTester $I) : void
    {
        $user = $this->signedInWithWeakPassword($I, 'weakpassword');
        $new = 'Changed-' . bin2hex($user->uuid->getBytes()) . '-9x';

        $I->amOnPage('/web.user.change-password/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-changePasswordForm']),
            [
                'currentPassword' => self::WEAK,
                'password' => $new,
                'password2' => $new,
            ],
        );

        $I->em()->clear();
        $saved = $I->em()->find(UserEntity::class, $user->id);
        $I->assertNotNull($saved);
        $I->assertTrue($I->grabService(Passwords::class)->verify($new, $saved->password), 'The password was not changed.');
    }

    public function emailChangeIsRequested(RegressionTester $I) : void
    {
        $user = $this->signedInWithWeakPassword($I, 'weakemail');

        $I->amOnPage('/web.user.change-email/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-changeEmailForm']),
            [
                'currentPassword' => self::WEAK,
                'email' => 'new-' . $user->email,
            ],
        );

        $I->assertSame(1, $I->em()->getRepository(UserEmailChangeRequestEntity::class)->count(['user' => $user->id]));
    }

    private function signedInWithWeakPassword(RegressionTester $I, string $label) : UserEntity
    {
        $user = $I->createUser($label);
        $user->password = $I->grabService(Passwords::class)->hash(self::WEAK);
        $I->em()->flush();

        $I->amOnPage('/web.user.login/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-loginForm']),
            [
                'username' => $user->username,
                'password' => self::WEAK,
            ],
        );

        return $user;
    }
}
