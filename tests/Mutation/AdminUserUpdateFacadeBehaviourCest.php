<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Core\AutoLoginTokenService;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Facade\AdminUserUpdateFacade;
use App\UI\Admin\User\Edit\EditUserValues;
use Tests\Support\MutationTester;

/**
 * What AdminUserUpdateFacade promises: deactivating an account ends its "stay logged in" records.
 *
 * Target: app/Model/Facade/AdminUserUpdateFacade.php
 * Missed because: the end of the "stay logged in" records was not asserted
 * Found: 2026-12-17 by `make infection` (the facade was split by action 2026-12-18)
 */
class AdminUserUpdateFacadeBehaviourCest
{
    public function deactivatingAnAccountEndsItsStayLoggedInRecords(MutationTester $I) : void
    {
        $user = $I->createUser('infacdeactivate');
        $I->grabService(AutoLoginTokenService::class)->issue($user, '127.0.0.1', null, null);
        $I->assertSame(1, $I->em()->getRepository(UserAutoLoginEntity::class)->count(['user' => $user->id]));
        $values = new EditUserValues();
        $values->name = $user->name;
        $values->surname = $user->surname;
        $values->username = $user->username;
        $values->isActive = false;
        $uuid = $user->uuid->toString();
        // a request reads the account fresh: the shared EntityManager of the test still holds its empty list of records
        $I->em()->clear();

        $I->grabService(AdminUserUpdateFacade::class)->update($uuid, $values);

        $I->assertSame(0, $I->em()->getRepository(UserAutoLoginEntity::class)->count(['user' => $user->id]), 'A deactivated account kept its records.');
    }
}
