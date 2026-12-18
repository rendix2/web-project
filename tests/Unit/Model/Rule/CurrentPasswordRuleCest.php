<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Enum\CurrentPasswordResult;
use App\Model\Rule\CurrentPasswordRule;
use ArrayObject;
use Tests\Support\UnitTester;

/**
 * CurrentPasswordRule: the limit comes before the password - a blocked account refuses even the right password and the hash is not compared.
 */
class CurrentPasswordRuleCest
{
    public function aBlockedAccountRefusesTheRightPasswordWithoutComparingIt(UnitTester $I) : void
    {
        $compared = new ArrayObject();

        $result = new CurrentPasswordRule()->decide(
            true,
            static function () use ($compared) : bool {
                $compared->append(1);

                return true;
            },
        );

        $I->assertSame(CurrentPasswordResult::Blocked, $result);
        $I->assertCount(0, $compared);
    }

    public function theRightPasswordIsCorrectWhenNothingBlocks(UnitTester $I) : void
    {
        $I->assertSame(CurrentPasswordResult::Correct, new CurrentPasswordRule()->decide(false, static fn () : bool => true));
    }

    public function aWrongPasswordIsWrongWhenNothingBlocks(UnitTester $I) : void
    {
        $I->assertSame(CurrentPasswordResult::Wrong, new CurrentPasswordRule()->decide(false, static fn () : bool => false));
    }

    public function theComparisonIsAskedExactlyOnce(UnitTester $I) : void
    {
        $compared = new ArrayObject();

        new CurrentPasswordRule()->decide(
            false,
            static function () use ($compared) : bool {
                $compared->append(1);

                return false;
            },
        );

        $I->assertCount(1, $compared);
    }
}
