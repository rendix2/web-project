<?php declare(strict_types=1);

namespace Tests\Regression\Account;

use Tests\Support\RegressionTester;

/**
 * A removed role stops working at the next request.
 *
 * Symptom: a removed role Admin kept working until the session ended.
 * Cause: the roles in the session were those of the sign in.
 * Fix: `Core/SessionIdentityService` reads the CURRENT roles of the account at every request.
 * Found: 2026-12-02
 * Fails without the fix: the administration would still answer 200 after the role is removed instead of 403; not re-run against the old code.
 */
class RemovedRoleStopsWorkingCest
{
    public function aRemovedRoleStopsWorkingAtTheNextRequest(RegressionTester $I) : void
    {
        $user = $I->createUser('inrole', true, 'Admin');
        $I->login($user->username, RegressionTester::PASSWORD);
        $I->amOnPage('/admin.user.list/');
        $I->seeResponseCodeIs(200);

        $user->roles->clear();
        $I->em()->flush();

        $I->seePageIsRefused('/admin.user.list/', 403);
    }
}
