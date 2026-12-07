<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Database\Fixtures\DemoUserFixture;
use App\Database\Fixtures\RoleFixture;
use App\Database\Fixtures\UserFixture;
use Nettrine\Fixtures\Loader\FixturesLoader;
use Tests\Support\IntegrationTester;

/**
 * `doctrine:fixtures:load` takes the fixtures from this loader: it scans their directory and hands the container to those of
 * nettrine's ContainerAwareInterface. Nothing is loaded into the database here.
 */
class FixturesCest
{
    public function theLoaderHasEveryFixtureInItsOrder(IntegrationTester $I) : void
    {
        $loader = $I->grabService(FixturesLoader::class);
        $loader->load();

        $classes = array_map(static fn (object $fixture) : string => $fixture::class, array_values($loader->getFixtures()));

        $I->assertSame([RoleFixture::class, UserFixture::class, DemoUserFixture::class], $classes);
    }
}
