<?php declare(strict_types=1);

namespace Tests\Unit\UI;

use App\UI\Grid\GridTimeFormatter;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use DateTimeImmutable;
use Tests\Support\UnitTester;

/**
 * GridTimeFormatter: the time of a grid is written in the zone of the application (the database gives UTC), with the time of day.
 */
class GridTimeFormatterCest
{
    private string $zone;

    public function _before() : void
    {
        $this->zone = date_default_timezone_get();
    }

    public function _after() : void
    {
        date_default_timezone_set($this->zone);
    }

    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('times')]
    public function itWritesTheTimeInTheZoneOfTheApplication(UnitTester $I, Example $example) : void
    {
        $zone = $example[0];
        $time = $example[1];
        $expected = $example[2];
        assert(is_string($zone) && is_string($time) && is_string($expected));

        date_default_timezone_set($zone);

        $I->assertSame($expected, new GridTimeFormatter()->format(new DateTimeImmutable($time)), $zone . ' ' . $time);
    }

    /**
     * Around midnight the date differs between UTC and Prague: the reason the formatter exists.
     *
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    protected function times() : array
    {
        return [
            'UTC stays' => ['UTC', '2026-12-07 08:09:10 UTC', '07.12.2026 08:09:10'],
            'Prague in winter (+1)' => ['Europe/Prague', '2026-12-07 08:09:10 UTC', '07.12.2026 09:09:10'],
            'Prague in summer (+2)' => ['Europe/Prague', '2026-07-07 08:09:10 UTC', '07.07.2026 10:09:10'],
            'the date moves after midnight' => ['Europe/Prague', '2026-12-31 23:30:00 UTC', '01.01.2027 00:30:00'],
            'the date moves back west' => ['America/New_York', '2026-12-31 03:00:00 UTC', '30.12.2026 22:00:00'],
            'a time given in another zone' => ['UTC', '2026-12-07 12:00:00 Europe/Prague', '07.12.2026 11:00:00'],
            'zero padded' => ['UTC', '2026-01-02 03:04:05 UTC', '02.01.2026 03:04:05'],
        ];
    }
}
