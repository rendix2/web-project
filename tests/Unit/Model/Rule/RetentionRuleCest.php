<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Rule\RetentionRule;
use DateTimeImmutable;
use Tests\Support\UnitTester;

/**
 * RetentionRule: how long app:cleanup keeps what it deletes. The numbers are the contract (an activation must stay 30 days so a new
 * activation e-mail can be asked for).
 */
class RetentionRuleCest
{
    public function attemptsAreKeptThirtyDays(UnitTester $I) : void
    {
        $I->assertSame('2030-05-16 12:00:00', new RetentionRule()->attemptsOlderThan($this->now())->format('Y-m-d H:i:s'));
    }

    public function anExpiredActivationStaysThirtyDays(UnitTester $I) : void
    {
        $I->assertSame('2030-05-16 12:00:00', new RetentionRule()->activationsExpiredBefore($this->now())->format('Y-m-d H:i:s'));
    }

    public function aGeoIpAnswerIsKeptSevenDays(UnitTester $I) : void
    {
        $I->assertSame('2030-06-08 12:00:00', new RetentionRule()->geoIpOlderThan($this->now())->format('Y-m-d H:i:s'));
    }

    public function anExpiredRequestGoesTheMomentItIsPast(UnitTester $I) : void
    {
        $now = $this->now();

        $I->assertEquals($now, new RetentionRule()->expiredBefore($now));
    }

    public function theMonthsOfTheWindowsFollowTheCalendar(UnitTester $I) : void
    {
        $rule = new RetentionRule();
        $march = new DateTimeImmutable('2030-03-10 08:30:00');

        $I->assertSame('2030-02-08 08:30:00', $rule->attemptsOlderThan($march)->format('Y-m-d H:i:s'));
        $I->assertSame('2030-03-03 08:30:00', $rule->geoIpOlderThan($march)->format('Y-m-d H:i:s'));
    }

    public function theInstantThatCameInIsNotChanged(UnitTester $I) : void
    {
        $now = $this->now();
        $rule = new RetentionRule();

        $results = [$rule->attemptsOlderThan($now), $rule->activationsExpiredBefore($now), $rule->geoIpOlderThan($now)];

        $I->assertCount(3, $results);
        $I->assertSame('2030-06-15 12:00:00', $now->format('Y-m-d H:i:s'));
    }

    private function now() : DateTimeImmutable
    {
        return new DateTimeImmutable('2030-06-15 12:00:00');
    }
}
