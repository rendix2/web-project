<?php declare(strict_types=1);

namespace App\Model\Facade;

use App\Core\AutoLoginTokenService;
use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserEntity;
use App\Service\PasswordChangedMailService;
use App\Service\PendingRequestsService;
use App\Service\UserPasswordService;
use Doctrine\DBAL\Exception as DbalException;

/**
 * The use-case "a signed in user changes his password".
 *
 * @package App\Model\Facade
 */
class PasswordChangeFacade
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly UserPasswordService    $passwords,
        private readonly AutoLoginTokenService  $tokens,
        private readonly PendingRequestsService $pendingRequests,
        private readonly PasswordChangedMailService $changedMail,
    )
    {
    }

    public function wasUsedBefore(UserEntity $user, #[\SensitiveParameter] string $plain) : bool
    {
        return $this->passwords->wasUsedBefore($user, $plain);
    }

    /**
     * The new password, and every "stay logged in" token and waiting link of the user is gone (the caller issues a new one for this device).
     *
     * @throws DbalException
     */
    public function change(UserEntity $user, #[\SensitiveParameter] string $plain) : void
    {
        $this->em
            ->wrapInTransaction(
                function () use ($user, $plain) : void {
                    $this->passwords->apply($user, $plain);
                    $this->tokens->revokeAll($user);
                    $this->pendingRequests->revoke($user);
                }
            );

        $this->changedMail->send($user);
    }
}
