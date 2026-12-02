<?php declare(strict_types=1);

namespace Tests\Integration;

use Tests\Support\IntegrationTester;

/**
 * The signed in identity is checked at every request (Core/SessionIdentityService), and a visitor that had to sign in comes back.
 */
class SessionIdentityCest
{
    /**
     * Regression 2026-12-02: the roles were those of the sign in, a removed role Admin kept working until the session ended.
     */
    public function aRemovedRoleStopsWorkingAtTheNextRequest(IntegrationTester $I) : void
    {
        $user = $I->createUser('inrole', true, 'Admin');
        $I->login($user->username, IntegrationTester::PASSWORD);
        $I->amOnPage('/admin.user.list/');
        $I->seeResponseCodeIs(200);

        $user->roles->clear();
        $I->em()->flush();

        $I->seePageIsRefused('/admin.user.list/', 403);
    }

    public function theVisitorComesBackAfterTheLogin(IntegrationTester $I) : void
    {
        $user = $I->createUser('inback', true, 'Admin');

        $I->seeLoginIsRequired('/admin.role.list/');
        $I->see('Pro tuto stránku se přihlaste.');
        $I->submitForm('#frm-loginForm', ['username' => $user->username, 'password' => IntegrationTester::PASSWORD]);

        $I->seeResponseCodeIs(200);
        $I->seeInCurrentUrl('/admin.role.list/');
    }
}
