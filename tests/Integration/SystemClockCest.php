<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Service\SystemClock;
use DateTimeImmutable;
use Nette\DI\Container;
use Psr\Clock\ClockInterface;
use Tests\Support\Clock\FixedClock;
use Tests\Support\IntegrationTester;

/**
 * The PSR-20 clock of the application is the service behind the interface and tells the real time in the zone of the application.
 */
class SystemClockCest
{
    public function theInterfaceIsTheSystemClock(IntegrationTester $I) : void
    {
        $clock = $I->grabService(ClockInterface::class);

        $I->assertInstanceOf(SystemClock::class, $clock);
    }

    public function testCanPutFixedClockInItsPlace(IntegrationTester $I) : void
    {
        $container = $I->grabService(Container::class);
        $fixed = new FixedClock(new DateTimeImmutable('2031-03-15 12:00:00'));
        $names = $container->findByType(ClockInterface::class);
        $I->assertCount(1, $names);

        $container->removeService($names[0]);
        $container->addService($names[0], $fixed);

        $I->assertSame($fixed, $container->getByType(ClockInterface::class));
    }

    public function itTellsTheRealTimeInTheZoneOfTheApplication(IntegrationTester $I) : void
    {
        $clock = $I->grabService(ClockInterface::class);
        $before = time();

        $now = $clock->now();

        $I->assertGreaterThanOrEqual($before, $now->getTimestamp());
        $I->assertLessThanOrEqual($before + 2, $now->getTimestamp());
        $I->assertSame(date_default_timezone_get(), $now->getTimezone()->getName());
    }

    public function everyCallReadsTheTimeAgain(IntegrationTester $I) : void
    {
        $clock = $I->grabService(ClockInterface::class);

        $first = $clock->now();
        usleep(1100000);
        $second = $clock->now();

        $I->assertGreaterThan($first->getTimestamp(), $second->getTimestamp());
    }
}
