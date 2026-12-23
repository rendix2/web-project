<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\RoleEntity;
use DateTimeImmutable;
use Nette\Neon\Entity;
use Nette\Neon\Neon;
use Nette\Utils\Random;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\NullAdapter;
use Symfony\Component\Cache\Adapter\RedisAdapter;
use Tests\Support\IntegrationTester;

/**
 * The result cache of Doctrine keeps nothing (a null adapter), even a query that asks for `enableResultCache()` is read from the database
 * every time. The metadata and the query cache are in Redis in the application and in memory in the tests (config/env/testDatabase.neon):
 * from Redis a test read the mapping of the entities from before a change for an hour (found in alfred, reproduced 2026-12-23: a broken
 * column name and a green sign in test).
 */
class DoctrineResultCacheIsOffCest
{
    public function theResultCacheIsTheNullAdapterAndTheTestsShareNoOtherCache(IntegrationTester $I) : void
    {
        $configuration = $I->grabService(EntityManagerDecorator::class)->getConfiguration();

        $I->assertInstanceOf(NullAdapter::class, $configuration->getResultCache());
        $I->assertInstanceOf(ArrayAdapter::class, $configuration->getMetadataCache());
        $I->assertInstanceOf(ArrayAdapter::class, $configuration->getQueryCache());
    }

    public function theApplicationKeepsTheMetadataAndTheQueriesInRedis(IntegrationTester $I) : void
    {
        $config = Neon::decodeFile(__DIR__ . '/../../config/ext/nettrine.neon');
        assert(is_array($config) && is_array($config['nettrine.orm']) && is_array($config['nettrine.orm']['managers']));
        $manager = $config['nettrine.orm']['managers']['default'];
        assert(is_array($manager));
        $cache = $manager['defaultCache'];

        $I->assertInstanceOf(Entity::class, $cache);
        $I->assertSame(RedisAdapter::class, $cache->value);
    }

    public function queryThatAsksForTheResultCacheStillSeesTheNewestData(IntegrationTester $I) : void
    {
        $em = $I->grabService(EntityManagerDecorator::class);
        $count = static function () use ($em) : int {
            $result = $em
                ->createQueryBuilder()
                ->select('COUNT(_role.id)')
                ->from(RoleEntity::class, '_role')
                ->getQuery()
                ->enableResultCache(3600)
                ->getSingleScalarResult();

            return (int) $result;
        };

        $before = $count();
        $role = new RoleEntity(new DateTimeImmutable());
        $role->name = 'ResultCacheProbe' . Random::generate(8, '0-9a-f');
        $role->description = 'a probe of the result cache';
        $em->persist($role);
        $em->flush();

        $I->assertSame($before + 1, $count());
    }
}
