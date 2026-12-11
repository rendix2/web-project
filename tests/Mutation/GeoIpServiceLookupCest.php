<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\GeoIpCacheEntity;
use App\Model\Rule\GeoIpRule;
use App\Service\GeoIpService;
use App\Service\SystemClock;
use ArrayObject;
use Codeception\Stub;
use Contributte\Guzzlette\ClientFactory;
use DateTimeImmutable;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Tests\Support\MutationTester;
use Tracy\ILogger;

/**
 * The lookup of a PUBLIC address (GeoIpServiceCest covers the local ones): what is asked from the provider, what is stored, the
 * cache of 7 days, the answers for a failed or unsuccessful lookup. The provider is a Guzzle MockHandler, the database is real.
 *
 * Target: app/Service/GeoIpService.php
 * Missed because: only the addresses that never leave the server were tested; the lookup, the cache of 7 days and the failures were not
 * Found: 2026-12-17 by `make infection`
 */
class GeoIpServiceLookupCest
{
    private const string IP = '198.51.100.77';

    public function aPublicAddressIsAskedOverHttpsWithTheShortListOfFieldsAndStored(MutationTester $I) : void
    {
        $sent = $this->recorder();
        $config = $this->recorder();
        $service = $this->service($I, [new Response(200, [], '{"success":true,"country_code":"CZ","city":"Brno"}')], $sent, $config);

        $I->assertSame(
            [
                'country' => 'CZ',
                'city' => 'Brno',
            ],
            $service->getInfo(self::IP),
        );

        $I->assertSame('https://ipwho.is/', $config['base_uri']);
        $I->assertSame(2.0, $config['timeout']);
        $I->assertSame(1.5, $config['connect_timeout']);
        $I->assertCount(1, $sent);
        $request = $sent->offsetGet(0);
        assert($request instanceof Request);
        $I->assertSame('GET', $request->getMethod());
        $I->assertSame(self::IP, ltrim($request->getUri()->getPath(), '/'));
        $I->assertSame('fields=success,country_code,city', urldecode($request->getUri()->getQuery()));
        $stored = $this->cacheOf($I);
        $I->assertSame('CZ', $stored->countryCode);
        $I->assertSame('Brno', $stored->city);
        $I->assertNotNull($stored->updatedAt);
        $I->assertEqualsWithDelta(time(), $stored->updatedAt->getTimestamp(), 5);
    }

    public function aFreshCacheIsUsedAndTheProviderIsNotAsked(MutationTester $I) : void
    {
        $this->cache($I, 'DE', 'Berlin', new DateTimeImmutable('-6 days -23 hours'));
        $sent = $this->recorder();

        $info = $this->service($I, [], $sent)->getInfo(self::IP);

        $I->assertSame(
            [
                'country' => 'DE',
                'city' => 'Berlin',
            ],
            $info,
        );
        $I->assertCount(0, $sent, 'The provider was asked for an address with a fresh cache.');
    }

    public function anOldCacheIsRefreshedAndTheSameRowIsUpdated(MutationTester $I) : void
    {
        $this->cache($I, 'DE', 'Berlin', new DateTimeImmutable('-7 days -1 hour'));
        $sent = $this->recorder();

        $info = $this->service($I, [new Response(200, [], '{"success":true,"country_code":"AT","city":"Wien"}')], $sent)->getInfo(self::IP);

        $I->assertSame(
            [
                'country' => 'AT',
                'city' => 'Wien',
            ],
            $info,
        );
        $I->assertCount(1, $sent);
        $I->assertSame(1, $I->em()->getRepository(GeoIpCacheEntity::class)->count(['ipAddress' => self::IP]), 'A second row was made for the same address.');
        $I->assertSame('Wien', $this->cacheOf($I)->city);
    }

    public function anOldCacheIsKeptWhenTheProviderFailsOrSaysNo(MutationTester $I) : void
    {
        $answersList = [
            new ConnectException('down', new Request('GET', 'x')),
            new Response(200, [], '{"success":false}'),
            new Response(200, [], 'not json'),
            new Response(200, [], '"text"'),
        ];

        foreach ($answersList as $answer) {
            $this->cache($I, 'DE', 'Berlin', new DateTimeImmutable('-8 days'));

            $info = $this->service($I, [$answer])->getInfo(self::IP);

            $I->assertSame(
                [
                    'country' => 'DE',
                    'city' => 'Berlin',
                ],
                $info,
                'The old cache was not the answer of a failed lookup.',
            );
            $I->assertSame('Berlin', $this->cacheOf($I)->city);
            $I->em()->clear();
            $I->em()->createQueryBuilder()->delete(GeoIpCacheEntity::class, '_c')->getQuery()->execute();
        }
    }

    public function anUnknownAddressWithoutCacheIsQuestionMarksAndNothingIsStored(MutationTester $I) : void
    {
        $answersList2 = [new ConnectException('down', new Request('GET', 'x')), new Response(200, [], '{"success":false}')];

        foreach ($answersList2 as $answer) {
            $info = $this->service($I, [$answer])->getInfo(self::IP);

            $I->assertSame(
                [
                    'country' => '??',
                    'city' => '??',
                ],
                $info,
            );
            $I->assertSame(0, $I->em()->getRepository(GeoIpCacheEntity::class)->count(['ipAddress' => self::IP]));
        }
    }

    public function missingFieldsOfSuccessfulAnswerAreQuestionMarks(MutationTester $I) : void
    {
        $info = $this->service($I, [new Response(200, [], '{"success":true,"country_code":null}')])->getInfo(self::IP);

        $I->assertSame(
            [
                'country' => '??',
                'city' => '??',
            ],
            $info,
        );
        $stored = $this->cacheOf($I);
        $I->assertSame('??', $stored->countryCode);
        $I->assertSame('??', $stored->city);
    }

    /**
     * @param list<Response|ConnectException> $answers
     * @param ArrayObject<int|string, mixed>|null $sent records the requests that reached the provider
     * @param ArrayObject<int|string, mixed>|null $config records the options the client was made with
     * @param ArrayObject<int|string, mixed>|null $logged records what was logged as [value, level]
     */
    private function service(
        MutationTester $I,
        array $answers,
        ?ArrayObject $sent = null,
        ?ArrayObject $config = null,
        ?ArrayObject $logged = null,
    ) : GeoIpService
    {
        $sent ??= $this->recorder();
        $config ??= $this->recorder();
        $logged ??= $this->recorder();
        $stack = HandlerStack::create(new MockHandler($answers));
        $stack->push(
            Middleware::mapRequest(
                static function (Request $request) use ($sent) : Request {
                    $sent->append($request);

                    return $request;
                },
            ),
        );
        $factory = Stub::makeEmpty(
            ClientFactory::class,
            [
                'createClient' => static function (array $options) use ($stack, $config) : Client {
                    foreach ($options as $key => $value) {
                        $config[$key] = $value;
                    }

                    return new Client(['handler' => $stack] + $options);
                },
            ],
        );

        return new GeoIpService(
            $factory,
            $I->grabService(EntityManagerDecorator::class),
            Stub::makeEmpty(
                ILogger::class,
                [
                    'log' => static function (mixed $value, string $level) use ($logged) : void {
                        $logged->append([$value, $level]);
                    },
                ],
            ),
            new SystemClock(),
            new GeoIpRule(),
        );
    }

    /**
     * @return ArrayObject<int|string, mixed>
     */
    private function recorder() : ArrayObject
    {
        return new ArrayObject();
    }

    private function cache(MutationTester $I, string $country, string $city, DateTimeImmutable $updatedAt) : void
    {
        $I->em()->clear();
        $I->em()->createQueryBuilder()->delete(GeoIpCacheEntity::class, '_c')->where('_c.ipAddress = :ip')->setParameter('ip', self::IP)->getQuery()->execute();
        $row = new GeoIpCacheEntity(new DateTimeImmutable());
        $row->ipAddress = self::IP;
        $row->countryCode = $country;
        $row->city = $city;
        $row->updatedAt = $updatedAt;
        $I->em()->persist($row);
        $I->em()->flush();
    }

    private function cacheOf(MutationTester $I) : GeoIpCacheEntity
    {
        $I->em()->clear();
        $row = $I->em()->getRepository(GeoIpCacheEntity::class)->findOneBy(['ipAddress' => self::IP]);
        $I->assertNotNull($row, 'The address is not in the cache.');

        return $row;
    }
}
