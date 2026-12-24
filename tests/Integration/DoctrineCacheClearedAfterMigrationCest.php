<?php declare(strict_types=1);

namespace Tests\Integration;

use Redis;
use Symfony\Component\Cache\Adapter\RedisAdapter;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\Support\IntegrationTester;

/**
 * The commands `make migrate` runs after the migrations delete the Doctrine cache (the prefix of config/ext/nettrine.neon) and
 * nothing else of Redis: the cache of the application and the sessions stay. In database 15, which nothing else uses; the caches
 * of the test container (in memory) are swapped for the Redis adapter of the application.
 */
class DoctrineCacheClearedAfterMigrationCest
{
    private const int DATABASE = 15;

    private const string APPLICATION_CACHE = 'nette.cache:doctrine-clear-probe';

    private const string SESSION = 'PHPREDIS_SESSION:doctrine-clear-probe';

    public function onlyDoctrineKeysAreDeleted(IntegrationTester $I) : void
    {
        $redis = new Redis();
        $redis->connect('web-project-redis');
        $redis->select(self::DATABASE);
        $redis->set(self::APPLICATION_CACHE, 'kept');
        $redis->set(self::SESSION, 'kept');

        $commands = [
            'orm:clear-cache:metadata',
            'orm:clear-cache:query',
        ];

        foreach ($commands as $command) {
            $redis->set('doctrine:doctrine-clear-probe', 'old mapping');
            $adapter = new RedisAdapter(RedisAdapter::createConnection('redis://web-project-redis/' . self::DATABASE), 'doctrine');
            $I->em()->getConfiguration()->setMetadataCache($adapter);
            $I->em()->getConfiguration()->setQueryCache($adapter);

            $exitCode = $I->grabService(Application::class)
                ->find($command)
                ->run(new ArrayInput([]), new BufferedOutput());

            $I->assertSame(0, $exitCode, $command);
            $I->assertFalse($redis->get('doctrine:doctrine-clear-probe'), $command);
            $I->assertSame('kept', $redis->get(self::APPLICATION_CACHE), $command);
            $I->assertSame('kept', $redis->get(self::SESSION), $command);
        }

        $redis->del(self::APPLICATION_CACHE, self::SESSION);
    }
}
