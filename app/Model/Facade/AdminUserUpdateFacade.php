<?php declare(strict_types=1);

namespace App\Model\Facade;

use App\Database\EntityManagerDecorator;
use App\Forms\Mapper\UserFormMapper;
use App\Model\Enum\AdminUserUpdateResult;
use App\Service\LastAdministratorService;
use App\Service\PendingRequestsService;
use App\Service\UserLookupService;
use App\UI\Admin\User\Edit\EditUserValues;
use Doctrine\DBAL\LockMode;
use Psr\Clock\ClockInterface;

/**
 * The administrator changes the plain fields of an account (name, user name, active, roles). The e-mail and the password are other actions:
 * `AdminUserEmailFacade`, `AdminUserPasswordFacade`.
 */
class AdminUserUpdateFacade
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly UserLookupService $users,
        private readonly UserFormMapper $userFormMapper,
        private readonly PendingRequestsService $pendingRequests,
        private readonly ClockInterface $clock,
        private readonly LastAdministratorService $administrators,
    )
    {
    }

    /**
     * Nothing is changed when the account is the last active administrator and is to be deactivated: that is asked BEFORE the entity is
     * touched, here and not in each caller (the form of the account and the quick edit of the list).
     */
    public function update(string $uuid, EditUserValues $values) : AdminUserUpdateResult
    {
        return $this->em
            ->wrapInTransaction(
                function () use ($uuid, $values) : AdminUserUpdateResult {
                    $userEntity = $this->users->byUuid($uuid);

                    if (!$values->isActive && $this->administrators->isLast($userEntity)) {
                        return AdminUserUpdateResult::LastAdministrator;
                    }

                    // read again under its lock: another request may have changed the account since it was loaded, and a value equal
                    // to the old snapshot would not be written. AFTER the lock of the role Admin (isLast()), the one order of the two.
                    $this->em->refresh($userEntity, LockMode::PESSIMISTIC_WRITE);

                    $wasActive = $userEntity->isActive;

                    $this->userFormMapper->apply($values, $userEntity);

                    $userEntity->forgetActivationDecidedByAdmin($wasActive);

                    if (!$values->isActive) {
                        // a deactivated user keeps nothing that logs him in (his session ends at the next request, AutoLoginService)
                        $userEntity->autoLogins->clear();
                        $this->pendingRequests->revoke($userEntity);
                    }

                    $userEntity->updatedAt = $this->clock->now();

                    return AdminUserUpdateResult::Saved;
                }
            );
    }
}
