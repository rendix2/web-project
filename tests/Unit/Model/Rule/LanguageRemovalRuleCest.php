<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Enum\LanguageRemovalProblem;
use App\Model\Rule\LanguageRemovalRule;
use LogicException;
use Tests\Support\UnitTester;

/**
 * LanguageRemovalRule: the default language stays, a used one too.
 */
class LanguageRemovalRuleCest
{
    public function theDefaultAndTheUsedLanguageStay(UnitTester $I) : void
    {
        $rule = new LanguageRemovalRule();

        $I->assertSame(
            LanguageRemovalProblem::IsDefault,
            $rule->problemOf(true, static fn () : int => throw new LogicException('not to be asked')),
        );
        $I->assertSame(LanguageRemovalProblem::HasUsers, $rule->problemOf(false, static fn () : int => 1));
        $I->assertNull($rule->problemOf(false, static fn () : int => 0));
    }
}
