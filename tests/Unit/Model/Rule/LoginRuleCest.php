<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Enum\LoginVerdict;
use App\Model\Rule\LoginRule;
use ArrayObject;
use Tests\Support\UnitTester;

/**
 * LoginRule: the ORDER of the decisions of a sign in (limits, the account, the password, "not active") and that the expensive ones
 * are asked only when the decision gets there. The security properties: an unknown user and a wrong password are the same message, "not
 * active" is never said before the right password, a refusal by the limit does not count as a failed attempt.
 */
class LoginRuleCest
{
    public function aBlockedAddressWinsAndNobodyAsksAboutTheUserName(UnitTester $I) : void
    {
        $asked = new ArrayObject();

        $verdict = new LoginRule()->blockedBy(
            true,
            static function () use ($asked) : bool {
                $asked->append('username');

                return true;
            },
        );

        $I->assertSame(LoginVerdict::IpBlocked, $verdict);
        $I->assertCount(0, $asked);
    }

    public function aBlockedUserNameIsAskedOnlyWhenTheAddressIsFree(UnitTester $I) : void
    {
        $rule = new LoginRule();

        $I->assertSame(LoginVerdict::UsernameBlocked, $rule->blockedBy(false, static fn () : bool => true));
        $I->assertNull($rule->blockedBy(false, static fn () : bool => false));
    }

    public function unknownUserNeverAsksForPasswordCheck(UnitTester $I) : void
    {
        $asked = new ArrayObject();

        $verdict = new LoginRule()->verdict(
            null,
            true,
            static function (string $hash) use ($asked) : bool {
                $asked->append($hash);

                return true;
            },
        );

        $I->assertSame(LoginVerdict::UnknownUser, $verdict);
        $I->assertCount(0, $asked);
    }

    public function theStoredHashIsWhatThePasswordIsComparedWith(UnitTester $I) : void
    {
        $got = new ArrayObject();

        new LoginRule()->verdict(
            'the-stored-hash',
            true,
            static function (string $hash) use ($got) : bool {
                $got->append($hash);

                return true;
            },
        );

        $I->assertSame(['the-stored-hash'], $got->getArrayCopy());
    }

    public function aWrongPasswordIsRefusedWhetherTheAccountIsActiveOrNot(UnitTester $I) : void
    {
        $rule = new LoginRule();

        $I->assertSame(LoginVerdict::WrongPassword, $rule->verdict('h', true, static fn () : bool => false));
        // never "not active" before the right password: it would tell which accounts exist and are switched off
        $I->assertSame(LoginVerdict::WrongPassword, $rule->verdict('h', false, static fn () : bool => false));
    }

    public function theRightPasswordOfAnInactiveAccountIsSaidSo(UnitTester $I) : void
    {
        $I->assertSame(LoginVerdict::NotActive, new LoginRule()->verdict('h', false, static fn () : bool => true));
    }

    public function theRightPasswordOfAnActiveAccountLetsTheUserIn(UnitTester $I) : void
    {
        $I->assertSame(LoginVerdict::Allowed, new LoginRule()->verdict('h', true, static fn () : bool => true));
    }

    public function unknownUserAndWrongPasswordAnswerWithTheSameKey(UnitTester $I) : void
    {
        $unknown = new LoginRule()->verdict(null, true, static fn () : bool => false);
        $wrong = new LoginRule()->verdict('h', true, static fn () : bool => false);

        $I->assertNotSame($unknown, $wrong);
        $I->assertSame($unknown->errorKey(), $wrong->errorKey());
        $I->assertSame('web-user-login.error.invalidCredentials', $wrong->errorKey());
    }

    public function everyVerdictHasItsKeyAndItsCountingOfAttempts(UnitTester $I) : void
    {
        $expected = [
            'IpBlocked' => ['web-user-login.error.ipBlocked', false],
            'UsernameBlocked' => ['web-user-login.error.userBlocked', false],
            'UnknownUser' => ['web-user-login.error.invalidCredentials', true],
            'WrongPassword' => ['web-user-login.error.invalidCredentials', true],
            'NotActive' => ['web-user-login.error.userNotActive', false],
            'Allowed' => [null, false],
        ];

        $seen = [];

        foreach (LoginVerdict::cases() as $case) {
            $seen[] = $case->name;
            $I->assertSame($expected[$case->name][0], $case->errorKey(), $case->name);
            $I->assertSame($expected[$case->name][1], $case->isFailedAttempt(), $case->name);
        }

        $I->assertSame(array_keys($expected), $seen);
    }
}
