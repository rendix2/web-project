<?php declare(strict_types=1);

namespace App\Service;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserEmailChangeRequestEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordRequestEntity;

/**
 * The links that wait in a mailbox to change an account: a pending e-mail change and a forgotten password. A change of the
 * credentials (password, e-mail, deactivation) ends them all - otherwise whoever knew the old password could ask for an e-mail
 * change, wait for the owner to secure the account and only then confirm it.
 *
 * @package App\Service
 */
class PendingRequestsService
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
    )
    {
    }

    public function revoke(UserEntity $user) : void
    {
        $this->em
            ->createQueryBuilder()
            ->delete(UserEmailChangeRequestEntity::class, '_request')
            ->where('_request.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->execute();

        $this->em
            ->createQueryBuilder()
            ->delete(UserPasswordRequestEntity::class, '_request')
            ->where('_request.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->execute();

        // the identity map may still hold the removed rows
        $user->passwordRequests->clear();
    }
}
