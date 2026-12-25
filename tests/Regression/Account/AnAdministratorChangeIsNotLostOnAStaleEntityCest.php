<?php declare(strict_types=1);

namespace Tests\Regression\Account;

use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use App\Model\Facade\AdminUserRoleRemoveFacade;
use App\Model\Facade\AdminUserUpdateFacade;
use App\UI\Admin\User\Edit\EditUserValues;
use Tests\Support\RegressionTester;

/**
 * Symptom: a deactivation or a removal of a role by an administrator was answered as done and changed nothing, when another request
 * had just activated the account or given the role.
 * Cause: the change was applied to the entity loaded earlier; equal to that snapshot, Doctrine writes nothing.
 * Fix: the account is read again under its lock (after the lock of the role Admin, the one order of the two locks).
 * Found: 2026-12-25
 * Fails without the fix: the account stays active, the role stays.
 */
class AnAdministratorChangeIsNotLostOnAStaleEntityCest
{
    public function theAccountIsDeactivated(RegressionTester $I) : void
    {
        $user = $I->createUser('staleactive', false);
        // another request activates the account
        $I->em()->getConnection()->update('users', ['is_active' => 'true'], ['id' => $user->id]);

        $values = new EditUserValues();
        $values->name = $user->name;
        $values->surname = $user->surname;
        $values->username = $user->username;
        $values->isActive = false;
        $I->grabService(AdminUserUpdateFacade::class)->update($user->uuid->toString(), $values);

        $I->assertFalse($this->reread($I, $user)->isActive);
    }

    public function theRoleIsRemoved(RegressionTester $I) : void
    {
        $user = $I->createUser('stalerole');
        $role = $I->em()->getRepository(RoleEntity::class)->findOneBy(['name' => 'Admin']);
        $I->assertNotNull($role);
        // the roles are loaded, then another request gives one more
        $user->roles->toArray();
        $role->users->toArray();
        $I->em()
            ->getConnection()
            ->insert(
                'user_role',
                [
                    'user_id' => $user->id,
                    'role_id' => $role->id,
                ],
            );

        $I->grabService(AdminUserRoleRemoveFacade::class)->remove($user, $role);

        $names = [];

        foreach ($this->reread($I, $user)->roles as $left) {
            $names[] = $left->name;
        }

        $I->assertNotContains('Admin', $names);
    }

    private function reread(RegressionTester $I, UserEntity $user) : UserEntity
    {
        $I->em()->clear();
        $saved = $I->em()->find(UserEntity::class, $user->id);
        $I->assertNotNull($saved);

        return $saved;
    }
}
