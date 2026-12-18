<?php declare(strict_types=1);

namespace App\Service;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserEntity;
use Exception;

/**
 * Finds the account an administrator works on (the pages address a user by its uuid).
 */
class UserLookupService
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
    )
    {
    }

    /**
     * @throws Exception there is no such user
     */
    public function byUuid(string $uuid) : UserEntity
    {
        $userEntity = $this->em->getRepository(UserEntity::class)->findOneByUuid($uuid);

        if ($userEntity === null) {
            throw new Exception('User not found');
        }

        return $userEntity;
    }

    /**
     * @throws Exception there is no such user
     */
    public function byId(int|string $id) : UserEntity
    {
        $userEntity = $this->em->getRepository(UserEntity::class)->findOneBy(['id' => $id]);

        if ($userEntity === null) {
            throw new Exception('User not found');
        }

        return $userEntity;
    }
}
