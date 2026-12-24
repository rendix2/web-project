<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Enum\AutoLoginStep;
use App\Model\Rule\AutoLoginRule;
use ArrayObject;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Tests\Support\UnitTester;

/**
 * AutoLoginRule: what the start of a request does about the cookie, and who stays signed in after a password change.
 */
class AutoLoginRuleCest
{
    public function theRecordOfTheDeviceIsRenewedOnlyForItsOwnAccount(UnitTester $I) : void
    {
        $rule = new AutoLoginRule();

        $I->assertTrue($rule->isRecordOfTheChangedUser(7, 7));
        $I->assertFalse($rule->isRecordOfTheChangedUser(8, 7));
    }

    /**
     * @param Example<int, bool|string> $example
     */
    #[DataProvider('steps')]
    public function theFactsGiveTheStep(UnitTester $I, Example $example) : void
    {
        $isForward = $example[0];
        $signedIn = $example[1];
        $refused = $example[2];
        assert(is_bool($isForward) && is_bool($signedIn) && is_bool($refused));

        $step = new AutoLoginRule()->step($isForward, fn () : bool => $signedIn, fn () : bool => $refused);

        $I->assertSame($example[3], $step->name, json_encode([$isForward, $signedIn, $refused]));
    }

    public function aForwardAsksNothing(UnitTester $I) : void
    {
        /** @var ArrayObject<int, string> $asked */
        $asked = new ArrayObject();

        $step = new AutoLoginRule()->step(
            true,
            function () use ($asked) : bool {
                $asked[] = 'signedIn';

                return false;
            },
            function () use ($asked) : bool {
                $asked[] = 'refused';

                return true;
            },
        );

        $I->assertSame(AutoLoginStep::Skip, $step);
        $I->assertCount(0, $asked);
    }

    public function aSignedInVisitorIsNotAskedWhetherTheSessionWasRefused(UnitTester $I) : void
    {
        /** @var ArrayObject<int, string> $asked */
        $asked = new ArrayObject();

        $step = new AutoLoginRule()->step(
            false,
            fn () : bool => true,
            function () use ($asked) : bool {
                $asked[] = 'refused';

                return true;
            },
        );

        $I->assertSame(AutoLoginStep::Skip, $step);
        $I->assertCount(0, $asked);
    }

    /**
     * @param Example<int, bool|int|string|null> $example
     */
    #[DataProvider('devices')]
    public function onlyTheDeviceOfTheUserWhoChangedTheirOwnPasswordStaysSignedIn(UnitTester $I, Example $example) : void
    {
        $signedIn = $example[0];
        $signedInId = $example[1];
        $changedUserId = $example[2];
        assert(is_bool($signedIn) && (is_int($signedInId) || is_string($signedInId) || $signedInId === null) && is_int($changedUserId));

        $I->assertSame(
            $example[3],
            new AutoLoginRule()->staysSignedIn($signedIn, $signedInId, $changedUserId),
            json_encode([$signedIn, $signedInId, $changedUserId])
        );
    }

    /**
     * forward, signed in, session refused, step
     *
     * @return array<string, array{0: bool, 1: bool, 2: bool, 3: string}>
     */
    protected function steps() : array
    {
        return [
            'a forward' => [true, false, false, 'Skip'],
            'a forward of a signed in visitor' => [true, true, false, 'Skip'],
            'a signed in visitor' => [false, true, false, 'Skip'],
            'a refused session' => [false, false, true, 'ForgetSession'],
            'a visitor with no session' => [false, false, false, 'TryCookie'],
        ];
    }

    /**
     * signed in, id of the signed in user, id of the user whose password changed, stays
     *
     * @return array<string, array{0: bool, 1: int|string|null, 2: int, 3: bool}>
     */
    protected function devices() : array
    {
        return [
            'the own password' => [true, 5, 5, true],
            'the password of another user (an administrator)' => [true, 1, 5, false],
            'not signed in' => [false, null, 5, false],
            'not signed in, but the same id' => [false, 5, 5, false],
            'the id as text is not the id' => [true, '5', 5, false],
        ];
    }
}
