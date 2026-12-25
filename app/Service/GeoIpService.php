<?php declare(strict_types=1);

namespace App\Service;

use App\Database\EntityManagerDecorator;
use App\Database\Types\IpAddressType;
use App\Model\Entity\GeoIpCacheEntity;
use App\Model\Rule\GeoIpRule;
use Contributte\Guzzlette\ClientFactory;
use GuzzleHttp\Client;
use Nette\Utils\Json;
use Psr\Clock\ClockInterface;
use Throwable;
use Tracy\ILogger;

/**
 * The country and the city of an IP address (the records of logins and of "stay logged in"), cached in the database for 7 days.
 *
 * Provider: ipwho.is over HTTPS (no key; `fields` limits the answer to what is stored). Until 2026-11-18 it was ip-api.com,
 * whose free plan has no HTTPS at all: every lookup sent the IP address of a visitor over plain HTTP.
 * A private, loopback or reserved address is never sent out ("Local").
 */
class GeoIpService
{
    public const string BASE_URI = 'https://ipwho.is/';

    private readonly Client $client;

    public function __construct(
        private readonly ClientFactory          $clientFactory,
        private readonly EntityManagerDecorator $em,
        private readonly ILogger                $logger,
        private readonly ClockInterface $clock,
        private readonly GeoIpRule $rules,
    )
    {
        $this->client = $this->clientFactory
            ->createClient(
                [
                    'base_uri' => self::BASE_URI,
                    'timeout'  => 2.0,
                    'connect_timeout' => 1.5,
                ],
            );
    }

    /**
     * @return array{country: string, city: string}
     */
    public function getInfo(string $ip) : array
    {
        if ($this->rules->isLocal($ip)) {
            return [
                'country' => GeoIpRule::LOCAL,
                'city' => GeoIpRule::LOCAL,
            ];
        }

        // two first sign ins at the same moment may store an address twice: the newest row counts
        /** @var GeoIpCacheEntity|null $cache */
        $cache = $this->em
            ->getRepository(GeoIpCacheEntity::class)
            ->createQueryBuilder('_geoIpCache')
            ->where('_geoIpCache.ipAddress = :ipAddress')
            ->setParameter('ipAddress', $ip, IpAddressType::NAME)
            ->orderBy('_geoIpCache.updatedAt', 'DESC')
            ->addOrderBy('_geoIpCache.id', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        if ($cache !== null && $this->rules->isFresh($cache->updatedAt, $this->clock->now())) {
            return [
                'country' => $cache->countryCode,
                'city' => $cache->city,
            ];
        }

        try {
            $response = $this->client
                ->request(
                    'GET',
                    rawurlencode($ip),
                    [
                        'query' => ['fields' => 'success,country_code,city'],
                    ],
                );
            $data = Json::decode($response->getBody()->getContents(), true);

            $found = $this->rules->parse($data);

            if ($found !== null) {
                if ($cache === null) {
                    $cache = new GeoIpCacheEntity($this->clock->now());
                    $cache->ipAddress = $ip;
                }

                $cache->countryCode = $found['country'];
                $cache->city = $found['city'];
                $cache->updatedAt = $this->clock->now();

                // what is returned below is the row that was just saved: the same country and city as $found
                $this->em->persist($cache);
                $this->em->flush();
            }
        } catch (Throwable $exception) {
            // the lookup is only extra information of a login: it never stops one
            $this->logger->log($exception, ILogger::WARNING);
        }

        if ($cache !== null) {
            return [
                'country' => $cache->countryCode,
                'city' => $cache->city,
            ];
        }

        return [
            'country' => GeoIpRule::UNKNOWN,
            'city' => GeoIpRule::UNKNOWN,
        ];
    }
}
