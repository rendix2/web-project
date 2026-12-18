<?php declare(strict_types=1);

namespace Tests\Integration;

use Nette\Caching\Cache;
use Nette\Caching\Storage;
use Nette\Caching\Storages\RedisStorage;
use Redis;
use Tests\Support\IntegrationTester;

/**
 * The cache of the application is the native RedisStorage of nette/caching 4 (config/ext/redis.neon): the storage service is that class,
 * a saved value is a key `nette.cache:*` in database 0 and the tag index of the storage invalidates it (no SQLite journal).
 */
class RedisCacheStorageCest
{
    public function theStorageOfTheCacheIsRedis(IntegrationTester $I) : void
    {
        $I->assertInstanceOf(RedisStorage::class, $I->grabService(Storage::class));
    }

    public function savedValueLivesInDatabaseZeroAndTagInvalidatesIt(IntegrationTester $I) : void
    {
        $cache = new Cache($I->grabService(Storage::class), 'redis-cache-test');
        $redis = new Redis();
        $redis->connect('web-project-redis');
        $redis->select(0);

        $cache->save('key', 'value', [Cache::Tags => ['redis-cache-test-tag']]);

        $I->assertSame('value', $cache->load('key'));
        $keys = $redis->keys('nette.cache:*redis-cache-test*');
        $I->assertIsArray($keys);
        $I->assertNotSame([], $keys);

        $cache->clean([Cache::Tags => ['redis-cache-test-tag']]);

        $I->assertNull($cache->load('key'));
        $cache->remove('key');
    }
}
