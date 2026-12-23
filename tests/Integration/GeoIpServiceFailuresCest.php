<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\GeoIpCacheEntity;
use App\Model\Rule\GeoIpRule;
use App\Service\GeoIpService;
use Contributte\Guzzlette\ClientFactory;
use Contributte\Guzzlette\SnapshotStack;
use DateTimeImmutable;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Psr\Clock\ClockInterface;
use Tests\Support\Clock\FixedClock;
use Tests\Support\IntegrationTester;
use Tests\Support\Logger\CollectingLogger;
use Throwable;

/**
 * A lookup of the country that FAILS never stops a sign in and never stores a wrong answer (the network is not under our control):
 * a connection that fails, a 500, a body that is no JSON, an answer that says `success: false` and an answer of another shape all give
 * `??` (or the stale cached answer), no exception, no new row; the failure of the network is logged as a warning, a refusal of the
 * provider is not an error of ours. The provider is a Guzzle MockHandler, nothing leaves the machine.
 */
class GeoIpServiceFailuresCest
{
    private const string IP = '8.8.8.8';

    private EntityManagerDecorator $em;

    private ClockInterface $clock;

    public function _before(IntegrationTester $I) : void
    {
        $this->em = $I->grabService(EntityManagerDecorator::class);
        $this->clock = new FixedClock(new DateTimeImmutable('2026-12-23 10:00:00'));
        $this->forgetAddress();
    }

    public function _after() : void
    {
        $this->forgetAddress();
    }

    public function aFailedConnectionIsLoggedAndAnswersUnknown(IntegrationTester $I) : void
    {
        $logger = new CollectingLogger();
        $service = $this->service([new ConnectException('timeout', new Request('GET', 'x'))], $logger);

        $I->assertSame(
            [
                'country' => '??',
                'city' => '??',
            ],
            $service->getInfo(self::IP),
        );
        $I->assertSame(['warning: timeout'], $logger->logged(), 'The failure of the network is logged as a warning.');
        $I->assertNull($this->cacheRow(), 'Nothing was stored.');
    }

    public function aServerErrorIsLoggedAndAnswersUnknown(IntegrationTester $I) : void
    {
        $logger = new CollectingLogger();
        $service = $this->service([new Response(500, [], 'oops')], $logger);

        $I->assertSame(
            [
                'country' => '??',
                'city' => '??',
            ],
            $service->getInfo(self::IP),
        );
        $I->assertCount(1, $logger->logged());
        $I->assertStringStartsWith('warning: ', $logger->logged()[0]);
        $I->assertNull($this->cacheRow());
    }

    public function aBodyThatIsNoJsonIsLoggedAndAnswersUnknown(IntegrationTester $I) : void
    {
        $logger = new CollectingLogger();
        $service = $this->service([new Response(200, [], '<html>quota</html>')], $logger);

        $I->assertSame(
            [
                'country' => '??',
                'city' => '??',
            ],
            $service->getInfo(self::IP),
        );
        $I->assertCount(1, $logger->logged());
        $I->assertStringStartsWith('warning: ', $logger->logged()[0]);
        $I->assertNull($this->cacheRow());
    }

    public function anAnswerOfAnotherShapeIsNotStored(IntegrationTester $I) : void
    {
        $logger = new CollectingLogger();
        $service = $this->service([new Response(200, [], '["a","list"]'), new Response(200, [], '{"country_code":"CZ"}')], $logger);

        $I->assertSame('??', $service->getInfo(self::IP)['country']);
        $I->assertSame('??', $service->getInfo(self::IP)['country'], 'An answer without `success: true` is not believed.');
        $I->assertSame([], $logger->logged());
        $I->assertNull($this->cacheRow());
    }

    public function anAnswerThatIsNoSuccessIsNotStored(IntegrationTester $I) : void
    {
        $logger = new CollectingLogger();
        $service = $this->service([new Response(200, [], '{"success":false,"message":"limit"}')], $logger);

        $I->assertSame(
            [
                'country' => '??',
                'city' => '??',
            ],
            $service->getInfo(self::IP),
        );
        $I->assertSame([], $logger->logged(), 'A refusal of the provider is an answer, not an error of ours.');
        $I->assertNull($this->cacheRow(), 'A wrong answer is never cached.');
    }

    public function aStaleCacheSurvivesFailureOfTheProvider(IntegrationTester $I) : void
    {
        $cache = new GeoIpCacheEntity($this->clock->now()->modify('-8 days'));
        $cache->ipAddress = self::IP;
        $cache->countryCode = 'CZ';
        $cache->city = 'Praha';
        $cache->updatedAt = $this->clock->now()->modify('-8 days');
        $this->em->persist($cache);
        $this->em->flush();

        $logger = new CollectingLogger();
        $service = $this->service([new ConnectException('down', new Request('GET', 'x'))], $logger);

        $I->assertSame(
            [
                'country' => 'CZ',
                'city' => 'Praha',
            ],
            $service->getInfo(self::IP),
            'The stale answer is better than none.',
        );
        $I->assertCount(1, $logger->logged());
        $I->assertStringStartsWith('warning: ', $logger->logged()[0]);
    }

    public function aGoodAnswerIsStoredAndTheNextLookupDoesNotAskAgain(IntegrationTester $I) : void
    {
        $logger = new CollectingLogger();
        // one answer only: a second request would make the MockHandler throw, so the second lookup must come from the cache
        $service = $this->service([new Response(200, [], '{"success":true,"country_code":"DE","city":"Berlin"}')], $logger);

        $first = $service->getInfo(self::IP);
        $second = $service->getInfo(self::IP);
        $I->assertSame('DE', $first['country']);
        $I->assertSame('Berlin', $first['city']);
        $I->assertSame($first['city'], $second['city']);
        $I->assertSame([], $logger->logged());
    }

    /**
     * @param list<Response|Throwable> $answers
     */
    private function service(array $answers, CollectingLogger $logger) : GeoIpService
    {
        $factory = new ClientFactory(new SnapshotStack());
        $factory->setHandlerStack(HandlerStack::create(new MockHandler($answers)));

        return new GeoIpService($factory, $this->em, $logger, $this->clock, new GeoIpRule());
    }

    private function cacheRow() : ?GeoIpCacheEntity
    {
        $this->em->clear();

        return $this->em
            ->getRepository(GeoIpCacheEntity::class)
            ->findOneBy(['ipAddress' => self::IP]);
    }

    private function forgetAddress() : void
    {
        $row = $this->cacheRow();

        if ($row !== null) {
            $this->em->remove($row);
            $this->em->flush();
        }
    }
}
