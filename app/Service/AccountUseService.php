<?php declare(strict_types=1);

namespace App\Service;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserLoginEntity;

/**
 * Whether an account has a sign of use: changed after its registration (an activation, a new password, an administrator) or
 * signed in. An activation row alone does not say "never activated", one can be left over from before an administrator's decision
 * removed it. A used account is neither cleaned up nor given a new activation link. In doubt the account is used.
 */
class AccountUseService
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
    )
    {
    }

    public function isUsed(UserEntity $user) : bool
    {
        if ($user->updatedAt !== null) {
            return true;
        }

        return $this->em->getRepository(UserLoginEntity::class)->findOneBy(['user' => $user]) !== null;
    }
}
