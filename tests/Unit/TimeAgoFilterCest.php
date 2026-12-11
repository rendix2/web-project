<?php declare(strict_types=1);

namespace Tests\Unit;

use App\Latte\TimeAgoFilter;
use App\Service\SystemClock;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use DateTimeImmutable;
use Nette\Localization\Translator;
use Symfony\Component\Clock\NativeClock;
use Tests\Support\UnitTester;

/**
 * Which unit and number the filter |timeAgo says. The words of the three languages: Integration/TimeAgoTextsCest.
 */
class TimeAgoFilterCest
{
    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('times')]
    public function theLargestWholeUnitIsSaid(UnitTester $I, Example $example) : void
    {
        $time = $example[0];
        $expected = $example[1];
        assert(is_string($time) && is_string($expected));

        $now = new DateTimeImmutable('2026-12-07 12:00:00 Europe/Prague');

        $I->assertSame($expected, $this->filter()->format($now->modify($time), $now));
    }

    public function theZoneOfTheTimeDoesNotMatter(UnitTester $I) : void
    {
        $now = new DateTimeImmutable('2026-12-07 12:00:00 Europe/Prague');

        $I->assertSame('time-ago.past.hour 2', $this->filter()->format(new DateTimeImmutable('2026-12-07 09:00:00 UTC'), $now));
    }

    public function noTimeIsNoText(UnitTester $I) : void
    {
        $I->assertSame('', $this->filter()->format(null));
    }

    /**
     * @return list<array{string, string}>
     */
    protected function times() : array
    {
        return [
            ['+0 seconds', 'time-ago.now'],
            ['-59 seconds', 'time-ago.now'],
            ['-1 minute', 'time-ago.past.minute 1'],
            ['-59 minutes', 'time-ago.past.minute 59'],
            ['-23 hours', 'time-ago.past.hour 23'],
            ['-5 days', 'time-ago.past.day 5'],
            ['-4 months', 'time-ago.past.month 4'],
            ['-2 years -3 months', 'time-ago.past.year 2'],
            ['+3 days', 'time-ago.future.day 3'],
        ];
    }

    private function filter() : TimeAgoFilter
    {
        return new TimeAgoFilter(
            new class () implements Translator {
                public function translate(string|\Stringable $message, mixed ...$parameters) : string
                {
                    $count = $parameters[0] ?? null;

                    return $message . (is_int($count) ? ' ' . $count : '');
                }
            },
            new SystemClock(),
        );
    }
}
