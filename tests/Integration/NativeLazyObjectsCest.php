<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Entity\UserEntity;
use ReflectionClass;
use Tests\Support\IntegrationTester;

/**
 * Doctrine makes its lazy entities by PHP itself (nettrine: lazyNativeObjects). The former LazyGhost proxies needed
 * symfony/var-exporter 7 and held symfony/cache back with it.
 */
class NativeLazyObjectsCest
{
    public function anEntityThatIsNotLoadedIsLazyObjectOfPhp(IntegrationTester $I) : void
    {
        $user = $I->createUser('inlazy');
        $id = $user->id;
        $username = $user->username;
        $I->em()->clear();

        $reference = $I->em()->getReference(UserEntity::class, $id);
        $I->assertNotNull($reference);
        $class = new ReflectionClass($reference);

        $I->assertSame(UserEntity::class, $reference::class, 'No generated proxy class.');
        $I->assertTrue($class->isUninitializedLazyObject($reference));
        $I->assertSame($username, $reference->username);
        $I->assertFalse($class->isUninitializedLazyObject($reference));
    }
}
