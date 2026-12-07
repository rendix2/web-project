<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Entity\UserLoginEntity;
use App\Model\Enum\LoginMethod;
use Tests\Support\IntegrationTester;

/**
 * Every successful sign in is recorded, a refused one is not (those are UserLoginAttemptEntity).
 */
class LoginLogCest
{
    public function aSuccessfulSignInIsRecorded(IntegrationTester $I) : void
    {
        $user = $I->createUser('inloginlog');

        $I->login($user->username, IntegrationTester::PASSWORD);

        $logins = $I->em()->getRepository(UserLoginEntity::class)->findBy(['user' => $user->id]);
        $I->assertCount(1, $logins);
        $I->assertSame(LoginMethod::Password, $logins[0]->method);
        $I->assertNotSame('', $logins[0]->ipAddress);
    }

    public function aWrongPasswordIsNotRecorded(IntegrationTester $I) : void
    {
        $user = $I->createUser('inloginlogbad');

        $I->amOnPage('/web.user.login/');
        $I->submitForm('#frm-loginForm', ['username' => $user->username, 'password' => 'wrong-Password-1']);

        $I->assertSame(0, $I->em()->getRepository(UserLoginEntity::class)->count(['user' => $user->id]));
    }
}
