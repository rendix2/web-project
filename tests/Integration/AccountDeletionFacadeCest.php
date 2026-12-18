<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Entity\UserEntity;
use App\Model\Enum\AccountDeletionResult;
use App\Model\Facade\AccountDeletionFacade;
use Tests\Support\IntegrationTester;

/**
 * AccountDeletionFacade asks the last active administrator question itself, before anything is deleted, for every caller (the own account and the
 * list of the administration).
 */
class AccountDeletionFacadeCest
{
    public function anAccountIsDeleted(IntegrationTester $I) : void
    {
        $user = $I->createUser('facadedelete');
        $id = $user->id;

        $result = $I->grabService(AccountDeletionFacade::class)->delete($user);

        $I->assertSame(AccountDeletionResult::Deleted, $result);
        $I->assertNull($I->reload(UserEntity::class, $id), 'The account was not deleted.');
    }

    public function theLastActiveAdministratorIsNotDeleted(IntegrationTester $I) : void
    {
        $admin = $I->em()->getRepository(UserEntity::class)->findOneByUsername('TestUsername');
        $I->assertNotNull($admin);
        $id = $admin->id;

        // the account of all tests: whatever goes wrong here is rolled back
        $I->em()->getConnection()->beginTransaction();

        try {
            $result = $I->grabService(AccountDeletionFacade::class)->delete($admin);

            $I->assertSame(AccountDeletionResult::LastAdministrator, $result);
            $I->assertNotNull($I->reload(UserEntity::class, $id), 'The last administrator was deleted.');
        } finally {
            $I->em()->getConnection()->rollBack();
            $I->em()->clear();
        }
    }

    public function anAdministratorWhoIsNotTheLastOneIsDeleted(IntegrationTester $I) : void
    {
        $other = $I->createUser('facadedeleteadmin', true, 'Admin');
        $id = $other->id;

        $result = $I->grabService(AccountDeletionFacade::class)->delete($other);

        $I->assertSame(AccountDeletionResult::Deleted, $result);
        $I->assertNull($I->reload(UserEntity::class, $id));
    }
}
