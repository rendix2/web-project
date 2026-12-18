<?php declare(strict_types=1);

namespace App\Model\Rule;

use DateTimeImmutable;

/**
 * What the lookup of the country and the city of an IP address decides without a network or a database: which address is never sent out,
 * how long a cached answer is fresh and what of the answer of the provider is believed.
 */
class GeoIpRule
{
    public const string UNKNOWN = '??';

    public const string LOCAL = 'Local';

    private const string FRESH_FOR = '-7 days';

    /**
     * Loopback, private (10/8, 172.16/12, 192.168/16, fc00::/7) and reserved ranges, and anything that is not an IP address: it is never sent
     * to a third party. One `filter_var` says it all: with the flags it is `false` for a text that is not an address as well.
     */
    public function isLocal(string $ip) : bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }

    /**
     * A cached answer is fresh for 7 days (younger than that, exactly 7 days old is stale); a cache that was never filled is not fresh.
     */
    public function isFresh(?DateTimeImmutable $updatedAt, DateTimeImmutable $now) : bool
    {
        if ($updatedAt === null) {
            return false;
        }

        return $updatedAt > $now->modify(self::FRESH_FOR);
    }

    /**
     * The country and the city from the decoded answer of the provider, `null` when the provider did not say `success: true` (an error, a limit,
     * a quota page): that answer is not stored. A missing or not textual field is `??`.
     *
     * @return array{country: string, city: string}|null
     */
    public function parse(mixed $data) : ?array
    {
        if (!is_array($data) || ($data['success'] ?? null) !== true) {
            return null;
        }

        return [
            'country' => is_string($data['country_code'] ?? null) ? $data['country_code'] : self::UNKNOWN,
            'city' => is_string($data['city'] ?? null) ? $data['city'] : self::UNKNOWN,
        ];
    }
}
