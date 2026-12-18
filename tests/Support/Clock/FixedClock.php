<?php declare(strict_types=1);

namespace Tests\Support\Clock;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/**
 * A PSR-20 clock that shows the time it was given (and moves only when the test says so): the expiry of a link, a token or a limit is then
 * tested at the exact second instead of "somewhere around now".
 */
class FixedClock implements ClockInterface
{
    public function __construct(
        private DateTimeImmutable $now,
    )
    {
    }

    public function now() : DateTimeImmutable
    {
        return $this->now;
    }

    public function moveTo(DateTimeImmutable $now) : void
    {
        $this->now = $now;
    }
}
