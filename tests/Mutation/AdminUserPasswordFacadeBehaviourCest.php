<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Core\AutoLoginTokenService;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Facade\AdminUserPasswordFacade;
use Tests\Support\MutationTester;

/**
 * What AdminUserPasswordFacade promises: a new password of the administrator ends the "stay logged in" records.
 *
 * Target: app/Model/Facade/AdminUserPasswordFacade.php
 * Missed because: the end of the "stay logged in" records was not asserted
 * Found: 2026-12-17 by `make infection` (the facade was split by action 2026-12-18)
 */
class AdminUserPasswordFacadeBehaviourCest
{
    public function aNewPasswordOfTheAdministratorEndsTheStayLoggedInRecords(MutationTester $I) : void
    {
        $user = $I->createUser('infacpassword');
        $I->grabService(AutoLoginTokenService::class)->issue($user, '127.0.0.1', null, null);
        $uuid = $user->uuid->toString();
        $I->em()->clear();

        $I->grabService(AdminUserPasswordFacade::class)->changePassword($uuid, 'Another1234!xy');

        $I->assertSame(0, $I->em()->getRepository(UserAutoLoginEntity::class)->count(['user' => $user->id]), 'A new password left the records of the old one.');
    }
}
