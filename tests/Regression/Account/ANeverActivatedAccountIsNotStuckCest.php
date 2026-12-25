<?php declare(strict_types=1);

namespace Tests\Regression\Account;

use App\Model\Entity\UserActivationEntity;
use App\Model\Entity\UserEntity;
use App\Model\Facade\CleanupFacade;
use DateTimeImmutable;
use Tests\Support\RegressionTester;

/**
 * Symptom: an account that was never activated stayed for ever after `app:cleanup`: its username and e-mail were taken and no new
 * activation e-mail could be asked for.
 * Cause: the cleanup deleted the expired activation only.
 * Fix: the whole inactive account goes with it. An account an administrator deactivated has no activation and stays.
 * Found: 2026-12-25
 * Fails without the fix: the account is still there.
 */
class ANeverActivatedAccountIsNotStuckCest
{
    public function theAccountGoesWithItsExpiredActivation(RegressionTester $I) : void
    {
        $never = $this->inactive($I, 'neveractivated', '-60 days');
        $waiting = $this->inactive($I, 'stillwaiting', '-10 days');
        $deactivated = $I->createUser('deactivated', false);
        $active = $this->inactive($I, 'activeleftover', '-60 days');
        $active->isActive = true;
        $I->em()->flush();
        $ids = [$never->id, $waiting->id, $deactivated->id, $active->id];

        $I->grabService(CleanupFacade::class)->cleanUp();
        $I->em()->clear();

        $kept = [];

        foreach ($ids as $id) {
            $kept[] = $I->em()->find(UserEntity::class, $id) !== null;
        }

        $I->assertSame([false, true, true, true], $kept);
    }

    private function inactive(RegressionTester $I, string $label, string $registered) : UserEntity
    {
        $user = $I->createUser($label, false);
        $activation = new UserActivationEntity(new DateTimeImmutable($registered));
        $activation->user = $user;
        $activation->activationKeyHash = hash('sha256', $user->username);
        $I->em()->persist($activation);
        $I->em()->flush();

        return $user;
    }
}
