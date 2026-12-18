<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Rule\ExpiryRule;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use DateTimeImmutable;
use DateTimeZone;
use Tests\Support\UnitTester;

/**
 * ExpiryRule: valid up to and including the instant of the expiry, expired a microsecond later; the zone of an instant does not matter.
 */
class ExpiryRuleCest
{
    /**
     * @param Example<int, string|bool> $example
     */
    #[DataProvider('cases')]
    public function itDecidesAtTheExactInstant(UnitTester $I, Example $example) : void
    {
        $validUntil = $example[0];
        $now = $example[1];
        assert(is_string($validUntil) && is_string($now));

        $expired = new ExpiryRule()->isExpired(new DateTimeImmutable($validUntil), new DateTimeImmutable($now));

        $I->assertSame($example[2], $expired, 'valid until ' . $validUntil . ', now ' . $now);
    }

    public function theSameInstantInAnotherZoneIsTheSameInstant(UnitTester $I) : void
    {
        $rule = new ExpiryRule();
        $validUntil = new DateTimeImmutable('2030-01-01 12:00:00', new DateTimeZone('Europe/Prague'));
        $sameInstantInUtc = new DateTimeImmutable('2030-01-01 11:00:00', new DateTimeZone('UTC'));
        $oneSecondLaterInUtc = new DateTimeImmutable('2030-01-01 11:00:01', new DateTimeZone('UTC'));

        $I->assertFalse($rule->isExpired($validUntil, $sameInstantInUtc));
        $I->assertTrue($rule->isExpired($validUntil, $oneSecondLaterInUtc));
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: bool}>
     */
    protected function cases() : array
    {
        return [
            'long before' => ['2030-01-01 12:00:00', '2029-01-01 12:00:00', false],
            'a second before' => ['2030-01-01 12:00:00', '2030-01-01 11:59:59', false],
            'a microsecond before' => ['2030-01-01 12:00:00.000000', '2030-01-01 11:59:59.999999', false],
            'exactly the instant' => ['2030-01-01 12:00:00', '2030-01-01 12:00:00', false],
            'a microsecond after' => ['2030-01-01 12:00:00.000000', '2030-01-01 12:00:00.000001', true],
            'a second after' => ['2030-01-01 12:00:00', '2030-01-01 12:00:01', true],
            'long after' => ['2030-01-01 12:00:00', '2031-01-01 12:00:00', true],
            'the next day' => ['2030-01-01 23:59:59', '2030-01-02 00:00:00', true],
        ];
    }
}
