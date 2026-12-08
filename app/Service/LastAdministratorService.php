<?php declare(strict_types=1);

namespace App\Service;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserEntity;
use App\Model\Enum\BuiltInRole;

/**
 * The last active administrator stays one: without him nobody can administer the application. Asked before an account is deleted
 * or deactivated and before the role Admin is taken from it (the role itself cannot be deleted or renamed).
 *
 * @package App\Service
 */
class LastAdministratorService
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
    )
    {
    }

    /**
     * To be asked with the user as he is now, before the change is written into the entity.
     */
    public function isLast(UserEntity $user) : bool
    {
        $isAdministrator = false;

        foreach ($user->roles as $role) {
            $isAdministrator = $isAdministrator || $role->name === BuiltInRole::Admin->value;
        }

        if (!$isAdministrator || !$user->isActive) {
            return false;
        }

        $others = $this->em
            ->getRepository(UserEntity::class)
            ->createQueryBuilder('_user')
            ->select('COUNT(_user.id)')
            ->join('_user.roles', '_role')
            ->where('_role.name = :admin')
            ->andWhere('_user.isActive = :active')
            ->andWhere('_user.id <> :id')
            ->setParameter('admin', BuiltInRole::Admin->value)
            ->setParameter('active', true)
            ->setParameter('id', $user->id)
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $others === 0;
    }
}
