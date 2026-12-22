<?php declare(strict_types=1);

namespace App\Model\Facade;

use App\Core\AutoLoginTokenService;
use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordRequestEntity;
use App\Model\Enum\LinkState;
use App\Model\Rule\ExpiryRule;
use App\Model\Rule\LinkStateRule;
use App\Service\LinkTokenService;
use App\Service\PasswordChangedMailService;
use App\Service\PendingRequestsService;
use App\Service\RecordIdService;
use App\Service\UserLoginAttemptCheckService;
use App\Service\UserPasswordService;
use Doctrine\DBAL\Exception as DbalException;
use Psr\Clock\ClockInterface;

/**
 * The use-case "a new password by the link of the forgotten password e-mail".
 *
 * @package App\Model\Facade
 */
class PasswordResetFacade
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly UserPasswordService    $passwords,
        private readonly AutoLoginTokenService  $tokens,
        private readonly PendingRequestsService $pendingRequests,
        private readonly PasswordChangedMailService $changedMail,
        private readonly LinkTokenService       $linkTokens,
        private readonly RecordIdService        $recordIds,
        private readonly ClockInterface $clock,
        private readonly ExpiryRule $expiry,
        private readonly LinkStateRule $linkStates,
        private readonly UserLoginAttemptCheckService $loginAttempts,
    )
    {
    }

    /**
     * What the link is worth. The requests of a user whose link has expired are deleted (one expired link ends them all).
     *
     * @throws DbalException
     */
    public function inspect(string $userId, #[\SensitiveParameter] string $forgetKey) : LinkState
    {
        $id = $this->recordIds->parse($userId);
        $request = null;

        if ($id !== null) {
            $request = $this->em
                ->getRepository(UserPasswordRequestEntity::class)
                ->findOneBy(
                    [
                        'forgetKeyHash' => $this->linkTokens->hash($forgetKey),
                        'user' => $id,
                    ],
                );
        }

        $expired = $request !== null && $this->expiry->isExpired($request->validUntil, $this->clock->now());
        $state = $this->linkStates->stateOf($request !== null, $expired);

        if ($request !== null && $state === LinkState::Expired) {
            $this->forgetRequests($request->user);
            $this->em->flush();
        }

        return $state;
    }

    public function wasUsedBefore(UserEntity $user, string $plain) : bool
    {
        return $this->passwords->wasUsedBefore($user, $plain);
    }

    /**
     * The new password; the waiting links, every "stay logged in" token and the failed logins of the user are gone.
     *
     * @throws DbalException
     */
    public function reset(UserEntity $user, string $plain) : void
    {
        $this->em
            ->wrapInTransaction(
                function () use ($user, $plain) : void {
                    $this->passwords->apply($user, $plain);
                    $this->tokens->revokeAll($user);
                    $this->pendingRequests->revoke($user);
                    // the failed logins that made him ask for the reset must not block the new password (only his username, never the IP)
                    $this->loginAttempts->clearAttempts($user->username);
                }
            );

        $this->changedMail->send($user);
    }

    private function forgetRequests(UserEntity $user) : void
    {
        foreach ($this->em->getRepository(UserPasswordRequestEntity::class)->findBy(['user' => $user]) as $request) {
            $this->em->remove($request);
        }
    }
}
