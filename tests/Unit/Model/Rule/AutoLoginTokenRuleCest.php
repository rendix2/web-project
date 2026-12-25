<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Enum\AutoLoginTokenVerdict;
use App\Model\Rule\AutoLoginTokenRule;
use DateTimeImmutable;
use Tests\Support\UnitTester;

class AutoLoginTokenRuleCest
{
    public function theValidityMovesWithUseUpToTheNinetiethDay(UnitTester $I) : void
    {
        $rule = new AutoLoginTokenRule();
        $created = new DateTimeImmutable('2030-01-01 12:00:00');

        $I->assertEquals($created->modify('+30 days'), $rule->validUntil($created, $created));
        $I->assertEquals($created->modify('+90 days'), $rule->validUntil($created, $created->modify('+60 days')));
        $I->assertEquals($created->modify('+90 days'), $rule->validUntil($created, $created->modify('+75 days')));
        $I->assertEquals($created->modify('+89 days'), $rule->validUntil($created, $created->modify('+59 days')));
    }

    public function theReplacedTokenIsTakenForThirtySeconds(UnitTester $I) : void
    {
        $rule = new AutoLoginTokenRule();
        $at = new DateTimeImmutable('2030-01-01 12:00:00');

        $I->assertSame(AutoLoginTokenVerdict::Current, $rule->verdict(true, false, null, $at));
        $I->assertSame(AutoLoginTokenVerdict::JustReplaced, $rule->verdict(false, true, $at, $at->modify('+30 seconds')));
        $I->assertSame(AutoLoginTokenVerdict::Stolen, $rule->verdict(false, true, $at, $at->modify('+30 seconds +1 microsecond')));
        $I->assertSame(AutoLoginTokenVerdict::Stolen, $rule->verdict(false, true, null, $at));
        $I->assertSame(AutoLoginTokenVerdict::Stolen, $rule->verdict(false, false, $at, $at));
    }
}
