<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Entity\MailEntity;
use App\Model\Entity\UserEmailChangeRequestEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordRequestEntity;
use App\Model\Facade\PasswordChangeFacade;
use App\Model\Facade\PasswordResetFacade;
use App\Model\Facade\UserFacade;
use App\Service\UserEmailChangeService;
use App\UI\Admin\User\Edit\EditUserValues;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use DateTimeImmutable;
use Tests\Support\IntegrationTester;

/**
 * Regression (2026-12-07): a waiting e-mail change survived a change of the password, so whoever knew the old password could
 * confirm it afterwards and take the account over. A change of the credentials ends every waiting link.
 */
class PendingRequestsCest
{
    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('changes')]
    public function aChangeOfTheCredentialsEndsTheWaitingLinks(IntegrationTester $I, Example $example) : void
    {
        $change = $example[0];
        assert(is_string($change));

        $user = $I->createUser('inpending');
        $this->waitingLinks($I, $user);

        match ($change) {
            'password change' => $I->grabService(PasswordChangeFacade::class)->change($user, 'Another-Passw0rd-1'),
            'password reset' => $I->grabService(PasswordResetFacade::class)->reset($user, 'Another-Passw0rd-1'),
            'admin sets password' => $this->adminSaves($I, $user, 'Another-Passw0rd-1', $user->email, true),
            'admin sets email' => $this->adminSaves($I, $user, '', 'admin-' . $user->email, true),
            'admin deactivates' => $this->adminSaves($I, $user, '', $user->email, false),
            default => $I->fail('Unknown change: ' . $change),
        };

        $I->em()->clear();
        $I->assertSame(0, $I->em()->getRepository(UserEmailChangeRequestEntity::class)->count(['user' => $user->id]), $change . ': the e-mail change waits.');
        $I->assertSame(0, $I->em()->getRepository(UserPasswordRequestEntity::class)->count(['user' => $user->id]), $change . ': the password link waits.');
    }

    public function aConfirmedEmailEndsThePasswordLinkOfTheOldAddress(IntegrationTester $I) : void
    {
        $user = $I->createUser('inpendingmail');
        $token = $this->waitingLinks($I, $user);

        $I->grabService(UserEmailChangeService::class)->confirm((string) $user->id, $token);

        $I->assertSame(0, $I->em()->getRepository(UserPasswordRequestEntity::class)->count(['user' => $user->id]));
    }

    public function theLogOfTheMailsHasNoBody(IntegrationTester $I) : void
    {
        $fields = $I->em()->getClassMetadata(MailEntity::class)->getFieldNames();
        sort($fields);

        $I->assertSame(['createdAt', 'emailTo', 'id', 'subject', 'type', 'updatedAt'], $fields);
    }

    /**
     * @return list<array{string}>
     */
    protected function changes() : array
    {
        return [['password change'], ['password reset'], ['admin sets password'], ['admin sets email'], ['admin deactivates']];
    }

    private function adminSaves(IntegrationTester $I, UserEntity $user, string $password, string $email, bool $isActive) : void
    {
        $values = new EditUserValues();
        $values->name = $user->name;
        $values->surname = $user->surname;
        $values->username = $user->username;
        $values->isActive = $isActive;

        $facade = $I->grabService(UserFacade::class);
        $uuid = $user->uuid->toString();
        $facade->update($uuid, $values);
        $facade->changeEmail($uuid, $email);

        if ($password !== '') {
            $facade->changePassword($uuid, $password);
        }
    }

    /**
     * A pending e-mail change and a forgotten password link; returns the token of the e-mail change.
     */
    private function waitingLinks(IntegrationTester $I, UserEntity $user) : string
    {
        $token = bin2hex(random_bytes(32));

        $change = new UserEmailChangeRequestEntity();
        $change->user = $user;
        $change->newEmail = 'new-' . $user->email;
        $change->tokenHash = hash('sha256', $token);
        $change->cancelTokenHash = hash('sha256', 'cancel' . $token);

        $password = new UserPasswordRequestEntity();
        $password->user = $user;
        $password->forgetKeyHash = hash('sha256', 'forget' . $token);
        $password->validUntil = new DateTimeImmutable('+1 hour');

        $I->em()->persist($change);
        $I->em()->persist($password);
        $I->em()->flush();

        return $token;
    }
}
