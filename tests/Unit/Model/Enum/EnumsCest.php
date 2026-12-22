<?php declare(strict_types=1);

namespace Tests\Unit\Model\Enum;

use App\Model\Enum\FlashType;
use App\Model\Enum\LoginVerdict;
use Tests\Support\UnitTester;

/**
 * The enums that carry a little logic: the icon of a flash message and the answer of a sign in.
 */
class EnumsCest
{
    public function everyFlashTypeHasItsOwnFontAwesomeIcon(UnitTester $I) : void
    {
        $icons = [];

        foreach (FlashType::cases() as $type) {
            $I->assertMatchesRegularExpression('~^fas fa-[a-z-]+$~', $type->icon(), $type->name);
            $icons[] = $type->icon();
        }

        $I->assertCount(count(FlashType::cases()), array_unique($icons));
    }

    public function theValuesOfFlashTypesAreTheBootstrapAlertColours(UnitTester $I) : void
    {
        $I->assertSame(['success', 'danger', 'info', 'warning'], array_map(fn (FlashType $type) : string => $type->value, FlashType::cases()));
        $I->assertSame(FlashType::Danger, FlashType::from('danger'));
    }

    public function theMessageOfUnknownUserAndOfWrongPasswordIsTheSame(UnitTester $I) : void
    {
        $I->assertSame('web-user-login.error.invalidCredentials', LoginVerdict::UnknownUser->errorKey());
        $I->assertSame(LoginVerdict::UnknownUser->errorKey(), LoginVerdict::WrongPassword->errorKey());
    }

    public function everyRefusalHasKeyAndOnlyAllowedHasNone(UnitTester $I) : void
    {
        $keys = [];

        foreach (LoginVerdict::cases() as $verdict) {
            if ($verdict === LoginVerdict::Allowed) {
                $I->assertNull($verdict->errorKey());

                continue;
            }

            $key = $verdict->errorKey();
            $I->assertIsString($key, $verdict->name);
            $I->assertStringStartsWith('web-user-login.error.', $key);
            $keys[$verdict->name] = $key;
        }

        $I->assertSame('web-user-login.error.ipBlocked', $keys['IpBlocked']);
        $I->assertSame('web-user-login.error.userBlocked', $keys['UsernameBlocked']);
        $I->assertSame('web-user-login.error.userNotActive', $keys['NotActive']);
    }

    public function onlyWrongGuessCountsAsFailedAttempt(UnitTester $I) : void
    {
        $failed = [];

        foreach (LoginVerdict::cases() as $verdict) {
            if ($verdict->isFailedAttempt()) {
                $failed[] = $verdict->name;
            }
        }

        $I->assertSame(['UnknownUser', 'WrongPassword'], $failed);
    }
}
