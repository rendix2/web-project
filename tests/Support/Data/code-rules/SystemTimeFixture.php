<?php declare(strict_types=1);

namespace Tests\Support\Data\CodeRules;

use DateTime;
use DateTimeImmutable;

class SystemTimeFixture
{
    private const string Week = '-7 days';

    /** @return list<mixed> */
    public function forbidden(int $seconds) : array
    {
        $values = [];
        $values[] = new DateTimeImmutable(); // expect: time.system
        $values[] = new DateTime('+1 day'); // expect: time.system
        $values[] = new DateTimeImmutable(self::Week); // expect: time.system
        $values[] = new DateTimeImmutable("-{$seconds} seconds"); // expect: time.system
        $values[] = new DateTimeImmutable('-' . $seconds . ' seconds'); // expect: time.system
        $values[] = new DateTimeImmutable('first day of this month'); // expect: time.system
        $values[] = time(); // expect: time.system
        $values[] = microtime(); // expect: time.system
        $values[] = microtime(true); // expect: time.system
        $values[] = date('Y'); // expect: time.system
        $values[] = strtotime('+1 day'); // expect: time.system

        return $values;
    }

    /** @return list<mixed> */
    public function allowed(string $stored, int $timestamp, DateTimeImmutable $now) : array
    {
        $values = [];
        $values[] = new DateTimeImmutable($stored);
        $values[] = new DateTimeImmutable('2026-01-01');
        $values[] = new DateTimeImmutable('@' . $timestamp);
        $values[] = date('Y', $timestamp);
        $values[] = strtotime('+1 day', $timestamp);
        $values[] = $now->modify('+1 day');
        $values[] = hrtime(true);

        return $values;
    }
}
