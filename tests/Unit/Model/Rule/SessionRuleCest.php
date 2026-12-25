<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Enum\SessionVerdict;
use App\Model\Rule\SessionRule;
use ArrayObject;
use Tests\Support\UnitTester;

/**
 * SessionRule: the ORDER of what ends a session (account, active, password, device) and that the device is looked up only for a session that
 * nothing else has ended. A session ended for any reason is ended, but only the right reason triggers its side effect in the service.
 */
class SessionRuleCest
{
    public function aMissingAccountEndsTheSessionWhateverTheRest(UnitTester $I) : void
    {
        $verdict = new SessionRule()->decide(false, true, true, true, 5, static fn () : bool => true);

        $I->assertSame(SessionVerdict::UserGone, $verdict);
    }

    public function aDeactivatedAccountEndsItBeforeThePasswordIsLookedAt(UnitTester $I) : void
    {
        $verdict = new SessionRule()->decide(true, false, false, false, 5, static fn () : bool => false);

        $I->assertSame(SessionVerdict::Deactivated, $verdict);
    }

    public function aChangedPasswordEndsItBeforeTheDeviceIsLookedAt(UnitTester $I) : void
    {
        $asked = new ArrayObject();

        $verdict = new SessionRule()->decide(
            true,
            true,
            false,
            true,
            5,
            static function (int $id) use ($asked) : bool {
                $asked->append($id);

                return false;
            },
        );

        $I->assertSame(SessionVerdict::PasswordChanged, $verdict);
        $I->assertCount(0, $asked);
    }

    public function aDeviceTheUserSignedOutEndsTheSession(UnitTester $I) : void
    {
        $asked = new ArrayObject();

        $verdict = new SessionRule()->decide(
            true,
            true,
            true,
            true,
            42,
            static function (int $id) use ($asked) : bool {
                $asked->append($id);

                return false;
            },
        );

        $I->assertSame(SessionVerdict::DeviceSignedOut, $verdict);
        $I->assertSame([42], $asked->getArrayCopy());
    }

    public function aSessionWithNoDeviceNeverAsksAboutOne(UnitTester $I) : void
    {
        $asked = new ArrayObject();

        $verdict = new SessionRule()->decide(
            true,
            true,
            true,
            true,
            null,
            static function (int $id) use ($asked) : bool {
                $asked->append($id);

                return false;
            },
        );

        $I->assertSame(SessionVerdict::Valid, $verdict);
        $I->assertCount(0, $asked);
    }

    public function anExistingDeviceKeepsTheSessionValid(UnitTester $I) : void
    {
        $verdict = new SessionRule()->decide(true, true, true, true, 42, static fn (int $id) : bool => $id === 42);

        $I->assertSame(SessionVerdict::Valid, $verdict);
    }

    public function everyCombinationGivesTheVerdictOfTheFirstFailedCheck(UnitTester $I) : void
    {
        $rule = new SessionRule();
        $device = static fn () : bool => false;
        $flags = [false, true];

        foreach ($flags as $exists) {
            foreach ($flags as $active) {
                foreach ($flags as $current) {
                    $expected = SessionVerdict::DeviceSignedOut;

                    if (!$exists) {
                        $expected = SessionVerdict::UserGone;
                    } elseif (!$active) {
                        $expected = SessionVerdict::Deactivated;
                    } elseif (!$current) {
                        $expected = SessionVerdict::PasswordChanged;
                    }

                    $I->assertSame($expected, $rule->decide($exists, $active, $current, true, 1, $device), (int) $exists . (int) $active . (int) $current);
                }
            }
        }
    }

    public function theOthersSignedOutEndTheSessionBeforeTheDeviceIsAsked(UnitTester $I) : void
    {
        $verdict = new SessionRule()->decide(true, true, true, false, 5, static fn () : bool => true);

        $I->assertSame(SessionVerdict::SignedOutEverywhere, $verdict);
    }
}
