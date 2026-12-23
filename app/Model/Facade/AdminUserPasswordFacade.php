<?php declare(strict_types=1);

namespace App\Model\Facade;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserEntity;
use App\Service\PasswordChangedMailService;
use App\Service\PendingRequestsService;
use App\Service\UserLookupService;
use App\Service\UserPasswordService;

/**
 * The administrator sets a new password (the form refuses a used one). The history remembers it, the "stay logged in" records and waiting
 * links end and the owner is told.
 */
class AdminUserPasswordFacade
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly UserLookupService $users,
        private readonly UserPasswordService $userPasswords,
        private readonly PendingRequestsService $pendingRequests,
        private readonly PasswordChangedMailService $passwordChangedMail,
    )
    {
    }

    public function changePassword(string $uuid, #[\SensitiveParameter] string $plain) : UserEntity
    {
        $userEntity = $this->users->byUuid($uuid);

        $this->em
            ->wrapInTransaction(
                function () use ($userEntity, $plain) : void {
                    $this->userPasswords->apply($userEntity, $plain);
                    $userEntity->autoLogins->clear();
                    $this->pendingRequests->revoke($userEntity);
                }
            );

        $this->passwordChangedMail->send($userEntity);

        return $userEntity;
    }
}
