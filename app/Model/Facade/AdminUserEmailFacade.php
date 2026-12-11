<?php declare(strict_types=1);

namespace App\Model\Facade;

use App\Database\EntityManagerDecorator;
use App\Model\Rule\EmailChangeRule;
use App\Service\PendingRequestsService;
use App\Service\UserEmailChangeService;
use App\Service\UserLookupService;
use Psr\Clock\ClockInterface;

/**
 * The administrator changes the e-mail of an account (the only place that does it: never the quick edit of a list). The history remembers
 * it, waiting links end and the OLD address is told.
 */
class AdminUserEmailFacade
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly UserLookupService $users,
        private readonly PendingRequestsService $pendingRequests,
        private readonly UserEmailChangeService $emailChanges,
        private readonly EmailChangeRule $emailRule,
        private readonly ClockInterface $clock,
    )
    {
    }

    /**
     * @return bool false = it is the current e-mail, nothing happens
     */
    public function changeEmail(string $uuid, string $email) : bool
    {
        $userEntity = $this->users->byUuid($uuid);
        $oldEmail = $userEntity->email;

        if ($this->emailRule->isSameAddress($email, $oldEmail)) {
            return false;
        }

        $this->em
            ->wrapInTransaction(
                function () use ($userEntity, $email) : void {
                    $userEntity->changeEmail($email, $this->clock->now());
                    $userEntity->updatedAt = $this->clock->now();
                    $this->pendingRequests->revoke($userEntity);
                }
            );

        $this->emailChanges->tellAboutChangeByAdministrator($userEntity, $oldEmail);

        return true;
    }
}
