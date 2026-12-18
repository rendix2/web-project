<?php declare(strict_types=1);

namespace App\Service;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/**
 * The time of the application (PSR-20): code that needs "now" asks for this interface, so a test can give it another time.
 */
class SystemClock implements ClockInterface
{
    public function now() : DateTimeImmutable
    {
        return new DateTimeImmutable();
    }
}
