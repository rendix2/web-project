<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Entity\RoleEntity;
use App\Model\Enum\AdminRoleResult;
use App\Model\Enum\BuiltInRole;
use App\Model\Facade\AdminRoleCreateFacade;
use App\Model\Facade\AdminRoleDeleteFacade;
use App\Model\Facade\AdminRoleRenameFacade;
use App\Service\RoleLookupService;
use App\UI\Admin\Role\Create\CreateRoleValues;
use App\UI\Admin\Role\Edit\EditRoleValues;
use Tests\Support\IntegrationTester;

/**
 * The facades of the roles: the same refusal of the protected role for the form of a role and for the list, and the lookup of a role by an id
 * that may be anything.
 */
class AdminRoleFacadesCest
{
    public function aRoleIsCreatedRenamedAndDeleted(IntegrationTester $I) : void
    {
        $name = 'facaderole' . random_int(100000, 999999);
        $create = new CreateRoleValues();
        $create->name = $name;

        $role = $I->grabService(AdminRoleCreateFacade::class)->create($create);
        $id = $role->id;
        $role = $I->reload(RoleEntity::class, $id);
        $I->assertNotNull($role);
        $I->assertSame($name, $role->name);

        $edit = new EditRoleValues();
        $edit->name = $name . 'x';
        $renamed = $I->grabService(AdminRoleRenameFacade::class)->rename($role, $edit);
        $I->assertSame(AdminRoleResult::Done, $renamed);
        $role = $I->reload(RoleEntity::class, $id);
        $I->assertNotNull($role);
        $I->assertSame($name . 'x', $role->name);

        $deleted = $I->grabService(AdminRoleDeleteFacade::class)->delete($role);
        $I->assertSame(AdminRoleResult::Done, $deleted);
        $I->assertNull($I->reload(RoleEntity::class, $id), 'The role was not deleted.');
    }

    public function theAdminRoleIsNeitherRenamedNorDeleted(IntegrationTester $I) : void
    {
        $admin = $I->em()->getRepository(RoleEntity::class)->findOneBy(['name' => BuiltInRole::Admin->value]);
        $I->assertNotNull($admin);
        $id = $admin->id;
        $edit = new EditRoleValues();
        $edit->name = 'Boss';

        $renamed = $I->grabService(AdminRoleRenameFacade::class)->rename($admin, $edit);
        $deleted = $I->grabService(AdminRoleDeleteFacade::class)->delete($admin);

        $I->assertSame(AdminRoleResult::Protected, $renamed);
        $I->assertSame(AdminRoleResult::Protected, $deleted);
        $I->assertSame(BuiltInRole::Admin->value, $I->reload(RoleEntity::class, $id)?->name);
    }

    public function theAdminRoleMayBeSavedUnderItsOwnName(IntegrationTester $I) : void
    {
        $admin = $I->em()->getRepository(RoleEntity::class)->findOneBy(['name' => BuiltInRole::Admin->value]);
        $I->assertNotNull($admin);
        $edit = new EditRoleValues();
        $edit->name = BuiltInRole::Admin->value;

        $result = $I->grabService(AdminRoleRenameFacade::class)->rename($admin, $edit);

        $I->assertSame(AdminRoleResult::Done, $result);
    }

    public function aRoleIsFoundByIdAndMalformedIdsAreNoRole(IntegrationTester $I) : void
    {
        $admin = $I->em()->getRepository(RoleEntity::class)->findOneBy(['name' => BuiltInRole::Admin->value]);
        $I->assertNotNull($admin);
        $lookup = $I->grabService(RoleLookupService::class);

        $I->assertSame($admin->id, $lookup->byId((string) $admin->id)?->id);
        $I->assertNull($lookup->byId('abc'));
        $I->assertNull($lookup->byId('1; DROP TABLE role'));
        $I->assertNull($lookup->byId(''));
        $I->assertNull($lookup->byId('999999999999'));
    }
}
