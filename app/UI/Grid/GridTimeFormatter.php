<?php declare(strict_types=1);

namespace App\UI\Grid;

use DateTimeImmutable;
use DateTimeZone;

/**
 * A time in a grid, the same in every one: in the time zone of the application (the database gives it in UTC, around midnight
 * even the date differs), with the time of day. Guarded by tests/Unit/GridTimesAreFormattedInOnePlaceCest.
 */
class GridTimeFormatter
{
    public function format(DateTimeImmutable $time) : string
    {
        return $time->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('d.m.Y H:i:s');
    }
}
