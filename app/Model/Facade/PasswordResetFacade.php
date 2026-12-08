<?php declare(strict_types=1);

namespace App\Model\Facade;

use App\Core\AutoLoginTokenService;
use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordRequestEntity;
use App\Model\Enum\PasswordResetLinkState;
use App\Service\LinkTokenService;
use App\Service\PasswordChangedMailService;
use App\Service\PendingRequestsService;
use App\Service\UserPasswordService;
use DateTimeImmutable;
use Doctrine\DBAL\Exception as DbalException;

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
    )
    {
    }

    /**
     * What the link is worth. The requests of a user whose link has expired are deleted (one expired link ends them all).
     *
     * @throws DbalException
     */
    public function inspect(string $userId, string $forgetKey) : PasswordResetLinkState
    {
        $request = $this->em->getRepository(UserPasswordRequestEntity::class)->findOneBy(['forgetKeyHash' => $this->linkTokens->hash($forgetKey), 'user' => $userId]);

        if ($request === null) {
            return PasswordResetLinkState::Unknown;
        }

        if (new DateTimeImmutable() <= $request->validUntil) {
            return PasswordResetLinkState::Valid;
        }

        $this->forgetRequests($request->user);
        $this->em->flush();

        return PasswordResetLinkState::Expired;
    }

    public function wasUsedBefore(UserEntity $user, string $plain) : bool
    {
        return $this->passwords->wasUsedBefore($user, $plain);
    }

    /**
     * The new password; the waiting links and every "stay logged in" token of the user are gone.
     *
     * @throws DbalException
     */
    public function reset(UserEntity $user, string $plain) : void
    {
        $this->em->wrapInTransaction(
            function () use ($user, $plain) : void {
                $this->passwords->apply($user, $plain);
                $this->tokens->revokeAll($user);
                $this->pendingRequests->revoke($user);

                $this->em->persist($user);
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
