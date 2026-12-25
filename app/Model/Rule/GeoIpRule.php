<?php declare(strict_types=1);

namespace App\Model\Rule;

use DateTimeImmutable;
use Nette\Http\IPAddress;
use Nette\Utils\Strings;

/**
 * What the lookup of the country and the city of an IP address decides without a network or a database: which address is never sent out,
 * how long a cached answer is fresh and what of the answer of the provider is believed.
 */
class GeoIpRule
{
    public const string UNKNOWN = '??';

    public const string LOCAL = 'Local';

    private const string FRESH_FOR = '-7 days';

    /** the lengths of the columns of GeoIpCacheEntity */
    private const int COUNTRY_LENGTH = 2;

    private const int CITY_LENGTH = 255;

    /**
     * Loopback, private (10/8, 172.16/12, 192.168/16, fc00::/7) and reserved ranges, and anything that is not an IP address: it is never sent
     * to a third party. `IPAddress::isPublic()` says it all: only a publicly routable address is sent, a text that is not an address is not.
     */
    public function isLocal(string $ip) : bool
    {
        return IPAddress::tryFrom($ip)?->isPublic() !== true;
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

        $country = $data['country_code'] ?? null;
        $city = $data['city'] ?? null;

        // the text of an outside service goes to columns: a value too long would fail the flush and close the EntityManager
        return [
            'country' => is_string($country) && Strings::length($country) === self::COUNTRY_LENGTH ? $country : self::UNKNOWN,
            'city' => is_string($city) ? Strings::substring($city, 0, self::CITY_LENGTH) : self::UNKNOWN,
        ];
    }
}
