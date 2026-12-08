<?php declare(strict_types=1);

namespace Tests\Unit;

use App\UI\Grid\GridTimeFormatter;
use DateTimeImmutable;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\Support\UnitTester;

/**
 * Regression (2026-12-08): the grids of the password and e-mail history printed `createdAt->format('d.m.Y')`, the date in UTC.
 * A time of a grid is written by App\UI\Grid\GridTimeFormatter.
 */
class GridTimesAreFormattedInOnePlaceCest
{
    public function theTimeIsShownInTheZoneOfTheApplication(UnitTester $I) : void
    {
        $zone = date_default_timezone_get();
        date_default_timezone_set('Europe/Prague');

        try {
            $I->assertSame('16.01.2026 00:30:00', new GridTimeFormatter()->format(new DateTimeImmutable('2026-01-15 23:30:00 UTC')));
        } finally {
            date_default_timezone_set($zone);
        }
    }

    public function noGridFormatsTimeItself(UnitTester $I) : void
    {
        $offenders = [];
        $grids = 0;
        $root = dirname(__DIR__, 2);

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/app/UI', RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if (!$file instanceof SplFileInfo || !str_ends_with($file->getFilename(), 'Grid.php')) {
                continue;
            }

            $grids++;

            if (str_contains((string) file_get_contents($file->getPathname()), 'At->format(')) {
                $offenders[] = $file->getFilename();
            }
        }

        $I->assertGreaterThan(3, $grids);
        $I->assertSame([], $offenders);
    }
}
