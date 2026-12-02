<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordEntity;
use Nette\Security\Passwords;
use Tests\Support\IntegrationTester;

class PasswordRehashCest
{
    public function aWeakHashIsMadeAgainAtTheLogin(IntegrationTester $I) : void
    {
        $user = $I->createUser('inrehash');
        $weak = password_hash(IntegrationTester::PASSWORD, PASSWORD_BCRYPT, ['cost' => 4]);
        $user->password = $weak;
        $I->em()->flush();

        $I->login($user->username, IntegrationTester::PASSWORD);

        $saved = $I->reload(UserEntity::class, $user->id);
        $I->assertNotNull($saved);
        $I->assertNotSame($weak, $saved->password);
        $passwords = $I->grabService(Passwords::class);
        $I->assertTrue($passwords->verify(IntegrationTester::PASSWORD, $saved->password));
        $I->assertFalse($passwords->needsRehash($saved->password));
        // not a change of the password: no row of the history
        $I->assertSame(0, $I->em()->getRepository(UserPasswordEntity::class)->count(['user' => $user->id]));

        // the session that signed in goes on
        $I->amOnPage('/web.user.edit/');
        $I->seeInCurrentUrl('/web.user.edit/');
    }
}
