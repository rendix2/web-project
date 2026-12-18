<?php declare(strict_types=1);

namespace Tests\Regression\Account;

use App\Service\UserLoginAttemptCheckService;
use Codeception\Attribute\Group;
use Codeception\Util\Locator;
use Tests\Support\RegressionTester;

/**
 * A username longer than the column is a wrong username like any other.
 *
 * Symptom: signing in with a 5000 character username was a 500 ("value too long for type character varying(512)").
 * Cause: the failed attempt was stored with the whole text of the username in `user_login_attempt.username`, which holds 512 characters.
 * Fix: `UserLoginAttemptCheckService::normalize()` cuts the text to 512 characters (the length of a username) before it is stored or counted.
 * Found: 2026-12-18 by the Security/Injection tests.
 * Fails without the fix: the login form answers 500 with the long text and the attempt is not counted.
 */
// serial: the failed logins are limited per IP and every shard comes from the same one (`make test-parallel`)
#[Group('serial')]
class LongUsernameDoesNotBreakTheLoginCest
{
    public function _before(RegressionTester $I) : void
    {
        $I->em()->getConnection()->executeStatement("DELETE FROM user_login_attempt WHERE ip_address = '127.0.0.1'::inet");
    }

    public function _after(RegressionTester $I) : void
    {
        $I->em()->getConnection()->executeStatement("DELETE FROM user_login_attempt WHERE ip_address = '127.0.0.1'::inet");
    }

    public function aVeryLongUsernameIsRefusedLikeAnyWrongOne(RegressionTester $I) : void
    {
        $I->amOnPage('/web.user.login/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-loginForm']),
            [
                'username' => str_repeat('A', 5000),
                'password' => 'whatever',
            ],
        );
        $I->seeResponseCodeIs(200);

        $I->amOnPage('/web.user.edit/');
        $I->seeInCurrentUrl('/web.user.login/');
    }

    public function theLongUsernameCountsAsOneCounterWithItsCut(RegressionTester $I) : void
    {
        $service = $I->grabService(UserLoginAttemptCheckService::class);
        $long = str_repeat('B', 5000);

        for ($i = 0; $i < 5; $i++) {
            $service->logAttempt($long, '127.0.0.1');
        }

        $I->assertTrue($service->isUserNameBlocked($long));
        $I->assertTrue($service->isUserNameBlocked(str_repeat('b', 512)), 'The attempts are counted under the username cut to 512 characters.');
        $I->assertFalse($service->isUserNameBlocked(str_repeat('b', 511)));
    }
}
