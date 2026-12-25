<?php declare(strict_types=1);

namespace Tests\Regression\Account;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use App\Service\LastAdministratorService;
use Tests\Support\RegressionTester;

/**
 * Symptom: an account loaded as inactive, made the only active administrator by another request in the meantime, could be
 * deleted: nobody would be left to administer the application.
 * Cause: LastAdministratorService::isLast() took the roles and the flag from the entity, read before the lock of the role.
 * Fix: both are read from the database after the lock.
 * Found: 2026-12-25
 * Fails without the fix: isLast() answers false.
 */
class AStaleEntityStillIsTheLastAdministratorCest
{
    public function theDatabaseDecides(RegressionTester $I) : void
    {
        $user = $I->createUser('staleadmin');
        $role = $I->em()->getRepository(RoleEntity::class)->findOneBy(['name' => 'Admin']);
        $I->assertNotNull($role);
        $user->addRoleEntity($role);
        $user->isActive = false;
        $I->em()->flush();

        $this->setActive($I, $user->username, true);
        $this->setActive($I, 'TestUsername', false);

        try {
            $service = $I->grabService(LastAdministratorService::class);
            $isLast = $I->grabService(EntityManagerDecorator::class)->wrapInTransaction(static fn () : bool => $service->isLast($user));
        } finally {
            $this->setActive($I, 'TestUsername', true);
        }

        $I->assertTrue($isLast);
    }

    /**
     * Past the entity in memory, as another request would.
     */
    private function setActive(RegressionTester $I, string $username, bool $active) : void
    {
        $I->em()
            ->createQueryBuilder()
            ->update(UserEntity::class, '_user')
            ->set('_user.isActive', ':active')
            ->setParameter('active', $active)
            ->where('_user.username = :username')
            ->setParameter('username', $username)
            ->getQuery()
            ->execute();
    }
}
