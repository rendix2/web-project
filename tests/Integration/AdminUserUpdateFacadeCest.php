<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Entity\UserEntity;
use App\Model\Enum\AdminUserUpdateResult;
use App\Model\Facade\AdminUserUpdateFacade;
use App\UI\Admin\User\Edit\EditUserValues;
use Tests\Support\IntegrationTester;

/**
 * AdminUserUpdateFacade asks the last active administrator question itself, so the form of the account and the quick edit of the list
 * cannot forget it, and answers with what happened.
 */
class AdminUserUpdateFacadeCest
{
    public function theLastAdministratorIsNotChangedAtAll(IntegrationTester $I) : void
    {
        $admin = $I->em()->getRepository(UserEntity::class)->findOneByUsername('TestUsername');
        $I->assertNotNull($admin);
        $uuid = $admin->uuid->toString();
        $name = $admin->name;

        // the account of all tests: whatever goes wrong here is rolled back
        $I->em()->getConnection()->beginTransaction();

        try {
            $values = new EditUserValues();
            $values->name = 'Changed';
            $values->surname = 'Changed';
            $values->username = $admin->username;
            $values->isActive = false;

            $result = $I->grabService(AdminUserUpdateFacade::class)->update($uuid, $values);

            $I->assertSame(AdminUserUpdateResult::LastAdministrator, $result);
            $reloaded = $I->reload(UserEntity::class, $admin->id);
            $I->assertNotNull($reloaded);
            $I->assertTrue($reloaded->isActive);
            $I->assertSame($name, $reloaded->name, 'A refused update changed the other fields.');
        } finally {
            $I->em()->getConnection()->rollBack();
            $I->em()->clear();
        }
    }

    public function theLastAdministratorMayStillBeRenamedWhileActive(IntegrationTester $I) : void
    {
        $admin = $I->em()->getRepository(UserEntity::class)->findOneByUsername('TestUsername');
        $I->assertNotNull($admin);

        $I->em()->getConnection()->beginTransaction();

        try {
            $values = new EditUserValues();
            $values->name = 'Renamed';
            $values->surname = $admin->surname;
            $values->username = $admin->username;
            $values->isActive = true;

            $result = $I->grabService(AdminUserUpdateFacade::class)->update($admin->uuid->toString(), $values);

            $I->assertSame(AdminUserUpdateResult::Saved, $result);
            $I->assertSame('Renamed', $I->reload(UserEntity::class, $admin->id)?->name);
        } finally {
            $I->em()->getConnection()->rollBack();
            $I->em()->clear();
        }
    }

    public function anotherAccountIsDeactivatedAndTheResultSaysSo(IntegrationTester $I) : void
    {
        $user = $I->createUser('facadesaved');
        $values = new EditUserValues();
        $values->name = $user->name;
        $values->surname = $user->surname;
        $values->username = $user->username;
        $values->isActive = false;
        $uuid = $user->uuid->toString();
        $id = $user->id;

        $result = $I->grabService(AdminUserUpdateFacade::class)->update($uuid, $values);

        $I->assertSame(AdminUserUpdateResult::Saved, $result);
        $I->assertFalse($I->reload(UserEntity::class, $id)?->isActive);
    }
}
