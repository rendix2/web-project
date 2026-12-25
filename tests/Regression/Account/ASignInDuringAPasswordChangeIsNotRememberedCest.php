<?php declare(strict_types=1);

namespace Tests\Regression\Account;

use App\Core\AutoLoginTokenService;
use App\Model\Entity\UserAutoLoginEntity;
use App\Service\LoginLogService;
use App\Service\UserPasswordService;
use Codeception\Stub;
use Codeception\Util\Locator;
use Nette\DI\Container;
use Tests\Support\RegressionTester;

/**
 * Symptom: a "stay logged in" sign in with the old password, running while the owner reset the password, stayed signed in for good.
 * Cause: the token was made after the check of the password, past the revocation of the reset, and nothing ties a token to a password.
 * Fix: the token is made under the lock of the row of the user and only when the password is still the one signed in with.
 * Found: 2026-12-25
 * Fails without the fix: the account has one "stay logged in" record.
 */
class ASignInDuringAPasswordChangeIsNotRememberedCest
{
    public function noTokenIsMade(RegressionTester $I) : void
    {
        $user = $I->createUser('signinduringreset');
        $passwords = $I->grabService(UserPasswordService::class);
        $tokens = $I->grabService(AutoLoginTokenService::class);
        // the reset of the owner happens between the check of the password and the token
        $reset = function () use ($I, $user, $passwords, $tokens) : void {
            $passwords->apply($user, 'Reset-by-the-owner-77x');
            $tokens->revokeAll($user);
            $I->em()->flush();
        };
        $container = $I->grabService(Container::class);
        $names = $container->findByType(LoginLogService::class);
        $container->removeService($names[0]);
        $container->addService($names[0], Stub::make(LoginLogService::class, ['record' => $reset]));

        $I->amOnPage('/web.user.login/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-loginForm']),
            [
                'username' => $user->username,
                'password' => RegressionTester::PASSWORD,
                'stayLoggedIn' => true,
            ],
        );

        $I->em()->clear();
        $I->assertSame(0, $I->em()->getRepository(UserAutoLoginEntity::class)->count(['user' => $user->id]));
    }
}
