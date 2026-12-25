<?php declare(strict_types=1);

namespace Tests\Regression\Account;

use App\Model\Entity\UserActivationEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserLoginEntity;
use App\Model\Enum\LoginMethod;
use App\Model\Facade\ActivationFacade;
use App\Model\Facade\CleanupFacade;
use DateTimeImmutable;
use Tests\Support\RegressionTester;

/**
 * Symptom: the cleanup deletes an account that was used and later deactivated, with everything it owns; a new activation link lets
 * such an account activate itself again.
 * Cause: "inactive with an expired activation" was taken for "never activated"; an account activated by an administrator before
 * the activation row was removed with it still has one.
 * Fix: an account that was changed after its registration, or has signed in, stays.
 * Found: 2026-12-25
 * Fails without the fix: the signed in and the changed account are gone after the cleanup.
 */
class CleanupKeepsAnAccountThatWasUsedCest
{
    public function onlyTheUntouchedRegistrationGoes(RegressionTester $I) : void
    {
        $never = $this->withExpiredActivation($I, 'usednever');
        $signedIn = $this->withExpiredActivation($I, 'usedlogin');
        $changed = $this->withExpiredActivation($I, 'usedchanged');

        $login = new UserLoginEntity(new DateTimeImmutable('-60 days'));
        $login->user = $signedIn;
        $login->method = LoginMethod::Password;
        $login->ipAddress = '127.0.0.1';
        $I->em()->persist($login);
        $changed->updatedAt = new DateTimeImmutable('-60 days');
        $I->em()->flush();

        $ids = [$never->id, $signedIn->id, $changed->id];
        $I->grabService(CleanupFacade::class)->cleanUp();
        $I->em()->clear();

        $left = [];

        foreach ($ids as $id) {
            $left[] = $I->em()->getRepository(UserEntity::class)->find($id) !== null;
        }

        $I->assertSame([false, true, true], $left);
    }

    public function aUsedAccountGetsNoNewActivationLink(RegressionTester $I) : void
    {
        $signedIn = $this->withExpiredActivation($I, 'resendlogin');
        $changed = $this->withExpiredActivation($I, 'resendchanged');

        $login = new UserLoginEntity(new DateTimeImmutable('-60 days'));
        $login->user = $signedIn;
        $login->method = LoginMethod::Password;
        $login->ipAddress = '127.0.0.1';
        $I->em()->persist($login);
        $changed->updatedAt = new DateTimeImmutable('-60 days');
        $I->em()->flush();

        $users = [$signedIn, $changed];

        foreach ($users as $user) {
            $I->grabService(ActivationFacade::class)->resendActivation($user->email);
            $I->assertSame(0, $I->countSentMails($user->email));
        }
    }

    private function withExpiredActivation(RegressionTester $I, string $label) : UserEntity
    {
        $user = $I->createUser($label, false);
        $activation = new UserActivationEntity(new DateTimeImmutable());
        $activation->user = $user;
        $activation->activationKeyHash = hash('sha256', $label . $user->id);
        $activation->validUntil = new DateTimeImmutable('-31 days');
        $I->em()->persist($activation);
        $I->em()->flush();

        return $user;
    }
}
