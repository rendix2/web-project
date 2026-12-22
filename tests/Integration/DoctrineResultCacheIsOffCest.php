<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\RoleEntity;
use DateTimeImmutable;
use Nette\Utils\Random;
use Symfony\Component\Cache\Adapter\NullAdapter;
use Symfony\Component\Cache\Adapter\RedisAdapter;
use Tests\Support\IntegrationTester;

/**
 * The result cache of Doctrine keeps nothing (a null adapter), the metadata and the query cache are in Redis; even a query that asks for
 * `enableResultCache()` is read from the database every time.
 */
class DoctrineResultCacheIsOffCest
{
    public function theResultCacheIsTheNullAdapterAndTheOthersAreRedis(IntegrationTester $I) : void
    {
        $configuration = $I->grabService(EntityManagerDecorator::class)->getConfiguration();

        $I->assertInstanceOf(NullAdapter::class, $configuration->getResultCache());
        $I->assertInstanceOf(RedisAdapter::class, $configuration->getMetadataCache());
        $I->assertInstanceOf(RedisAdapter::class, $configuration->getQueryCache());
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
