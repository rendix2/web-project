<?php declare(strict_types=1);

namespace Tests\Regression\Account;

use App\Model\Entity\UserEmailChangeRequestEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordRequestEntity;
use App\Model\Enum\LinkState;
use App\Model\Facade\AdminUserEmailFacade;
use App\Model\Facade\AdminUserPasswordFacade;
use App\Model\Facade\AdminUserUpdateFacade;
use App\Model\Facade\PasswordChangeFacade;
use App\Model\Facade\PasswordResetFacade;
use App\Service\UserEmailChangeService;
use App\UI\Admin\User\Edit\EditUserValues;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use DateTimeImmutable;
use Nette\Utils\Random;
use Tests\Support\RegressionTester;

/**
 * A change of the credentials ends every waiting link.
 *
 * Symptom: a waiting e-mail change survived a change of the password.
 * Cause: the pending requests were not touched by the change of the credentials, so whoever knew the old password could confirm the change afterwards and take the account over.
 * Fix: `Service/PendingRequestsService::revoke()` is called by every way to change the password / e-mail or to deactivate (password change and reset, confirmed e-mail, administrator).
 * Found: 2026-12-07
 * Fails without the fix: a link of the five changes would still wait (asserted per change with the count of rows); not re-run against the old code.
 */
class ChangeOfCredentialsEndsWaitingLinksCest
{
    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('changes')]
    public function aChangeOfTheCredentialsEndsTheWaitingLinks(RegressionTester $I, Example $example) : void
    {
        $change = $example[0];
        assert(is_string($change));

        $user = $I->createUser('inpending');
        $token = $this->waitingLinks($I, $user);

        match ($change) {
            'password change' => $I->grabService(PasswordChangeFacade::class)->change($user, 'Another-Passw0rd-1'),
            'password reset' => $this->resetPassword($I, $user, $token),
            'admin sets password' => $this->adminSaves($I, $user, 'Another-Passw0rd-1', $user->email, true),
            'admin sets email' => $this->adminSaves($I, $user, '', 'admin-' . $user->email, true),
            'admin deactivates' => $this->adminSaves($I, $user, '', $user->email, false),
            default => $I->fail('Unknown change: ' . $change),
        };

        $I->em()->clear();
        $I->assertSame(0, $I->em()->getRepository(UserEmailChangeRequestEntity::class)->count(['user' => $user->id]), $change . ': the e-mail change waits.');
        $I->assertSame(0, $I->em()->getRepository(UserPasswordRequestEntity::class)->count(['user' => $user->id]), $change . ': the password link waits.');
    }

    public function aConfirmedEmailEndsThePasswordLinkOfTheOldAddress(RegressionTester $I) : void
    {
        $user = $I->createUser('inpendingmail');
        $token = $this->waitingLinks($I, $user);

        $I->grabService(UserEmailChangeService::class)->confirm((string) $user->id, $token);

        $I->assertSame(0, $I->em()->getRepository(UserPasswordRequestEntity::class)->count(['user' => $user->id]));
    }

    /**
     * @return list<array{string}>
     */
    protected function changes() : array
    {
        return [['password change'], ['password reset'], ['admin sets password'], ['admin sets email'], ['admin deactivates']];
    }

    private function adminSaves(RegressionTester $I, UserEntity $user, string $password, string $email, bool $isActive) : void
    {
        $values = new EditUserValues();
        $values->name = $user->name;
        $values->surname = $user->surname;
        $values->username = $user->username;
        $values->isActive = $isActive;

        $uuid = $user->uuid->toString();
        $I->grabService(AdminUserUpdateFacade::class)->update($uuid, $values);
        $I->grabService(AdminUserEmailFacade::class)->changeEmail($uuid, $email);

        if ($password !== '') {
            $I->grabService(AdminUserPasswordFacade::class)->changePassword($uuid, $password);
        }
    }

    /**
     * A pending e-mail change and a forgotten password link; returns the token of the e-mail change.
     */
    private function resetPassword(RegressionTester $I, UserEntity $user, string $token) : void
    {
        $facade = $I->grabService(PasswordResetFacade::class);
        $state = $I->linkStateOf(static fn () => $facade->reset((string) $user->id, 'forget' . $token, 'Another-Passw0rd-1'));
        $I->assertSame(LinkState::Valid, $state);
    }

    private function waitingLinks(RegressionTester $I, UserEntity $user) : string
    {
        $token = Random::generate(64, '0-9a-f');

        $change = new UserEmailChangeRequestEntity(new DateTimeImmutable());
        $change->user = $user;
        $change->newEmail = 'new-' . $user->email;
        $change->tokenHash = hash('sha256', $token);
        $change->cancelTokenHash = hash('sha256', 'cancel' . $token);

        $password = new UserPasswordRequestEntity(new DateTimeImmutable());
        $password->user = $user;
        $password->forgetKeyHash = hash('sha256', 'forget' . $token);
        $password->validUntil = new DateTimeImmutable('+1 hour');

        $I->em()->persist($change);
        $I->em()->persist($password);
        $I->em()->flush();

        return $token;
    }
}
