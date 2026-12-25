<?php declare(strict_types=1);

namespace Tests\Regression\Service;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\GeoIpCacheEntity;
use App\Model\Rule\GeoIpRule;
use App\Service\GeoIpService;
use App\Service\SystemClock;
use Codeception\Stub;
use Contributte\Guzzlette\ClientFactory;
use DateTimeImmutable;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use Tests\Support\RegressionTester;
use Tracy\ILogger;

/**
 * Symptom: with two cached rows of one address (two first sign ins at the same moment) the old row could be read, so the
 * provider was asked again and an old place was shown.
 * Cause: findOneBy() by the address takes whichever row the database gives first.
 * Fix: the newest row is asked for, as bb does.
 * Found: 2026-12-25 comparing the template with bb
 * Fails without the fix: the place of the old row comes back.
 */
class TheNewestCachedPlaceOfAnAddressIsUsedCest
{
    private const string IP = '9.9.9.9';

    public function theOlderRowOfTheSameAddressIsNotRead(RegressionTester $I) : void
    {
        $em = $I->grabService(EntityManagerDecorator::class);
        $old = $this->row($I, 'DE', 'Old', new DateTimeImmutable('-30 days'));
        $new = $this->row($I, 'CZ', 'New', new DateTimeImmutable('-1 hour'));
        // the provider has no answer prepared: the fresh row has to be enough
        $stack = HandlerStack::create(new MockHandler([]));
        $factory = Stub::makeEmpty(
            ClientFactory::class,
            [
                'createClient' => static fn (array $options) : Client => new Client(['handler' => $stack] + $options),
            ],
        );
        $service = new GeoIpService($factory, $em, Stub::makeEmpty(ILogger::class), new SystemClock(), new GeoIpRule());

        $I->assertSame(
            [
                'country' => 'CZ',
                'city' => 'New',
            ],
            $service->getInfo(self::IP),
        );

        $em->remove($old);
        $em->remove($new);
        $em->flush();
    }

    private function row(RegressionTester $I, string $country, string $city, DateTimeImmutable $updatedAt) : GeoIpCacheEntity
    {
        $row = new GeoIpCacheEntity($updatedAt);
        $row->ipAddress = self::IP;
        $row->countryCode = $country;
        $row->city = $city;
        $row->updatedAt = $updatedAt;
        $I->em()->persist($row);
        $I->em()->flush();

        return $row;
    }
}
