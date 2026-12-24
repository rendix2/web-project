<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\AdminUserRoleResult;
use App\Model\Enum\BuiltInRole;
use App\Model\Facade\AdminUserRoleAddFacade;
use App\Model\Facade\AdminUserRoleRemoveFacade;
use Tests\Support\IntegrationTester;

/**
 * Giving a role to an account and taking it away: the role Admin is not taken from the last active administrator, and a change sets the time of
 * the change.
 */
class AdminUserRoleFacadesCest
{
    public function aRoleIsGivenAndTakenAndTheAccountRemembersTheChange(IntegrationTester $I) : void
    {
        $user = $I->createUser('rolefacade');
        $normal = $this->role($I, BuiltInRole::Normal->value);
        $I->assertNull($user->updatedAt);

        $added = $I->grabService(AdminUserRoleAddFacade::class)->add($user, $normal);

        $I->assertSame(AdminUserRoleResult::Changed, $added);
        $id = $user->id;
        $I->assertSame([BuiltInRole::Normal->value], $this->roleNames($I, $id));
        // a request reads the account fresh: the test clears its EntityManager and loads both again
        $user = $I->reload(UserEntity::class, $id);
        $normal = $this->role($I, BuiltInRole::Normal->value);
        $I->assertNotNull($user);
        $I->assertNotNull($user->updatedAt);

        $removed = $I->grabService(AdminUserRoleRemoveFacade::class)->remove($user, $normal);

        $I->assertSame(AdminUserRoleResult::Changed, $removed);
        $I->assertSame([], $this->roleNames($I, $id));
    }

    public function theAdminRoleMayBeTakenFromAnAdministratorWhoIsNotTheLastOne(IntegrationTester $I) : void
    {
        $other = $I->createUser('roleotheradmin', true, BuiltInRole::Admin->value);
        $admin = $this->role($I, BuiltInRole::Admin->value);

        $result = $I->grabService(AdminUserRoleRemoveFacade::class)->remove($other, $admin);

        $I->assertSame(AdminUserRoleResult::Changed, $result);
        $I->assertSame([], $this->roleNames($I, $other->id));
    }

    public function theAdminRoleIsNotTakenFromTheLastActiveAdministrator(IntegrationTester $I) : void
    {
        $testUser = $I->em()->getRepository(UserEntity::class)->findOneByUsername('TestUsername');
        $I->assertNotNull($testUser);
        $admin = $this->role($I, BuiltInRole::Admin->value);
        $id = $testUser->id;

        // the account of all tests: whatever goes wrong here is rolled back
        $I->em()->getConnection()->beginTransaction();

        try {
            $result = $I->grabService(AdminUserRoleRemoveFacade::class)->remove($testUser, $admin);

            $I->assertSame(AdminUserRoleResult::LastAdministrator, $result);
            $I->assertContains(BuiltInRole::Admin->value, $this->roleNames($I, $id));
            $I->assertNull($I->reload(UserEntity::class, $id)?->updatedAt, 'A refused change touched the account.');
        } finally {
            $I->em()->getConnection()->rollBack();
            $I->em()->clear();
        }
    }

    public function anotherRoleIsTakenFromTheLastActiveAdministrator(IntegrationTester $I) : void
    {
        $testUser = $I->em()->getRepository(UserEntity::class)->findOneByUsername('TestUsername');
        $I->assertNotNull($testUser);
        $id = $testUser->id;

        // the account of all tests: rolled back at the end
        $I->em()->getConnection()->beginTransaction();

        try {
            $normal = $this->role($I, BuiltInRole::Normal->value);
            $I->grabService(AdminUserRoleAddFacade::class)->add($testUser, $normal);

            $result = $I->grabService(AdminUserRoleRemoveFacade::class)->remove($testUser, $normal);

            $I->assertSame(AdminUserRoleResult::Changed, $result);
            $I->assertSame([BuiltInRole::Admin->value], $this->roleNames($I, $id));
        } finally {
            $I->em()->getConnection()->rollBack();
            $I->em()->clear();
        }
    }

    private function role(IntegrationTester $I, string $name) : RoleEntity
    {
        $role = $I->em()->getRepository(RoleEntity::class)->findOneBy(['name' => $name]);
        $I->assertNotNull($role, 'The fixture role ' . $name . ' is missing.');

        return $role;
    }

    /**
     * @return list<string>
     */
    private function roleNames(IntegrationTester $I, int $userId) : array
    {
        $user = $I->reload(UserEntity::class, $userId);
        $I->assertNotNull($user);

        return array_values(array_map(static fn (RoleEntity $role) : string => $role->name, $user->roles->toArray()));
    }
}
