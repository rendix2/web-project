<?php declare(strict_types=1);

namespace App\Model\Rule;

use DateTimeImmutable;

/**
 * How long `app:cleanup` keeps what it deletes: the oldest instant that stays, for every kind of row. A row older than the instant goes.
 */
class RetentionRule
{
    /** the records of attempts (the limits look at minutes and hours back) */
    private const string ATTEMPTS = '-30 days';

    /** an expired activation stays this long: without it a new activation e-mail cannot be asked for */
    private const string ACTIVATIONS = '-30 days';

    /** the lookup of an IP address is asked again after 7 days anyway */
    private const string GEO_IP = '-7 days';

    public function attemptsOlderThan(DateTimeImmutable $now) : DateTimeImmutable
    {
        return $now->modify(self::ATTEMPTS);
    }

    public function activationsExpiredBefore(DateTimeImmutable $now) : DateTimeImmutable
    {
        return $now->modify(self::ACTIVATIONS);
    }

    public function geoIpOlderThan(DateTimeImmutable $now) : DateTimeImmutable
    {
        return $now->modify(self::GEO_IP);
    }

    /**
     * A request, a link or a token that has a `validUntil` goes as soon as it is past (the very instant it is valid up to still counts).
     */
    public function expiredBefore(DateTimeImmutable $now) : DateTimeImmutable
    {
        return $now;
    }
}
