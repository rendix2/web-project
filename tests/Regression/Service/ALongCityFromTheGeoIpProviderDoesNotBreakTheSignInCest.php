<?php declare(strict_types=1);

namespace Tests\Regression\Service;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\GeoIpCacheEntity;
use App\Model\Rule\GeoIpRule;
use App\Service\GeoIpService;
use App\Service\SystemClock;
use Codeception\Stub;
use Contributte\Guzzlette\ClientFactory;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Nette\Utils\Json;
use Tests\Support\RegressionTester;
use Tracy\ILogger;

/**
 * Symptom: a sign in from an address whose city (or country code) is longer than the column would end in an error.
 * Cause: the answer of the outside provider was saved as it came; the failed flush closed the EntityManager, which the rest of
 * the request needs, although GeoIpService caught the exception.
 * Fix: GeoIpRule cuts the city to the column and believes a country code only of two characters.
 * Found: 2026-12-25 reading the services that are not about accounts
 * Fails without the fix: the EntityManager is closed after the lookup.
 */
class ALongCityFromTheGeoIpProviderDoesNotBreakTheSignInCest
{
    private const string IP = '8.8.4.4';

    public function theAnswerIsCutToTheColumnsAndTheEntityManagerStaysOpen(RegressionTester $I) : void
    {
        $body = Json::encode(
            [
                'success' => true,
                'country_code' => 'CZECHIA',
                'city' => str_repeat('ž', 300),
            ],
        );
        $stack = HandlerStack::create(new MockHandler([new Response(200, [], $body)]));
        $factory = Stub::makeEmpty(
            ClientFactory::class,
            [
                'createClient' => static fn (array $options) : Client => new Client(['handler' => $stack] + $options),
            ],
        );
        $em = $I->grabService(EntityManagerDecorator::class);
        $service = new GeoIpService($factory, $em, Stub::makeEmpty(ILogger::class), new SystemClock(), new GeoIpRule());

        $answer = $service->getInfo(self::IP);

        $I->assertTrue($em->isOpen(), 'The rest of the request cannot write any more.');
        $I->assertSame(
            [
                'country' => '??',
                'city' => str_repeat('ž', 255),
            ],
            $answer,
        );
        $stored = $em->getRepository(GeoIpCacheEntity::class)->findOneBy(['ipAddress' => self::IP]);
        $I->assertNotNull($stored);
        $em->remove($stored);
        $em->flush();
    }
}
