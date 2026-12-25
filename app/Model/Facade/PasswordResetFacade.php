<?php declare(strict_types=1);

namespace App\Model\Facade;

use App\Core\AutoLoginTokenService;
use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordRequestEntity;
use App\Model\Enum\LinkState;
use App\Model\Rule\ExpiryRule;
use App\Model\Rule\LinkStateRule;
use App\Model\Rule\RecordIdRule;
use App\Service\LinkTokenService;
use App\Service\PasswordChangedMailService;
use App\Service\PasswordResetLinkException;
use App\Service\PendingRequestsService;
use App\Service\UserLoginAttemptCheckService;
use App\Service\UserPasswordService;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\LockMode;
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
        private readonly RecordIdRule $recordIdRule,
        private readonly ClockInterface $clock,
        private readonly ExpiryRule $expiry,
        private readonly LinkStateRule $linkStates,
        private readonly UserLoginAttemptCheckService $loginAttempts,
    )
    {
    }

    /**
     * Whether the link is valid; the requests of a user whose link has expired are deleted (one expired link ends them all).
     *
     * @throws PasswordResetLinkException the link is unknown or expired
     * @throws DbalException the requests of an expired link are deleted
     */
    public function check(string $userId, #[\SensitiveParameter] string $forgetKey) : void
    {
        $this->requestOfLink($userId, $forgetKey);
    }

    /**
     * Whether the user of a VALID link has used the password before.
     *
     * @throws PasswordResetLinkException the link is unknown or expired
     * @throws DbalException the requests of an expired link are deleted
     */
    public function wasUsedBefore(string $userId, #[\SensitiveParameter] string $forgetKey, #[\SensitiveParameter] string $plain) : bool
    {
        return $this->passwords->wasUsedBefore($this->requestOfLink($userId, $forgetKey)->user, $plain);
    }

    /**
     * The new password of the user of a VALID link: the secret and the expiry are checked HERE, in the action that changes the
     * password, not only when the page is shown (a signal sent to another action of the presenter skips `actionDefault()`).
     * The waiting links, every "stay logged in" token and the failed logins of the user are gone.
     *
     * @throws PasswordResetLinkException the link is unknown or expired, nothing was changed
     * @throws DbalException
     */
    public function reset(string $userId, #[\SensitiveParameter] string $forgetKey, #[\SensitiveParameter] string $plain) : void
    {
        $user = $this->requestOfLink($userId, $forgetKey)->user;

        $this->em
            ->wrapInTransaction(
                function () use ($user, $plain) : void {
                    // the same lock as of AutoLoginService::remember(): a sign in either has its token made before this and it is
                    // deleted here, or it waits and finds the new password
                    $this->em->lock($user, LockMode::PESSIMISTIC_WRITE);
                    $this->passwords->apply($user, $plain);
                    $this->tokens->revokeAll($user);
                    $this->pendingRequests->revoke($user);
                    // the failed logins that made him ask for the reset must not block the new password (only his username, never the IP)
                    $this->loginAttempts->clearAttempts($user->username);
                }
            );

        $this->changedMail->send($user);
    }

    /**
     * The ONE place that decides what a link is worth: one query for the secret and the user, then the expiry. An expired link ends the
     * requests of its user.
     *
     * @throws PasswordResetLinkException
     * @throws DbalException
     */
    private function requestOfLink(string $userId, #[\SensitiveParameter] string $forgetKey) : UserPasswordRequestEntity
    {
        $request = $this->findRequest($userId, $forgetKey);
        $expired = $request !== null && $this->expiry->isExpired($request->validUntil, $this->clock->now());
        $state = $this->linkStates->stateOf($request !== null, $expired);

        if ($request !== null && $state === LinkState::Expired) {
            $this->forgetRequests($request->user);
            $this->em->flush();
        }

        if ($request === null || $state !== LinkState::Valid) {
            throw new PasswordResetLinkException($state === LinkState::Valid ? LinkState::Unknown : $state);
        }

        return $request;
    }

    private function findRequest(string $userId, #[\SensitiveParameter] string $forgetKey) : ?UserPasswordRequestEntity
    {
        $id = $this->recordIdRule->parse($userId);

        if ($id === null || $forgetKey === '') {
            return null;
        }

        /** @var ?UserPasswordRequestEntity $request */
        $request = $this->em
            ->getRepository(UserPasswordRequestEntity::class)
            ->createQueryBuilder('_request')
            ->where('_request.forgetKeyHash = :hash')
            ->setParameter(
                'hash',
                $this->linkTokens
                    ->hash($forgetKey),
            )
            ->andWhere('_request.user = :user')
            ->setParameter('user', $id)
            ->getQuery()
            ->getOneOrNullResult();

        return $request;
    }

    private function forgetRequests(UserEntity $user) : void
    {
        foreach ($this->em->getRepository(UserPasswordRequestEntity::class)->findBy(['user' => $user]) as $request) {
            $this->em->remove($request);
        }
    }
}
