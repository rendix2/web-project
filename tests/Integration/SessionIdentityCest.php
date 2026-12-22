<?php declare(strict_types=1);

namespace Tests\Integration;

use Codeception\Util\Locator;
use Tests\Support\IntegrationTester;

/**
 * The signed in identity is checked at every request (Core/SessionIdentityService), and a visitor that had to sign in comes back.
 */
class SessionIdentityCest
{
    public function theVisitorComesBackAfterTheLogin(IntegrationTester $I) : void
    {
        $user = $I->createUser('inback', true, 'Admin');

        $I->seeLoginIsRequired('/admin.role.list/');
        $I->see('Pro tuto stránku se přihlaste.');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-loginForm']),
            [
                'username' => $user->username,
                'password' => IntegrationTester::PASSWORD,
            ],
        );

        $I->seeResponseCodeIs(200);
        $I->seeInCurrentUrl('/admin.role.list/');
    }
}
