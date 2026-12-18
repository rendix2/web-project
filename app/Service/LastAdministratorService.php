<?php declare(strict_types=1);

namespace App\Service;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserEntity;
use App\Model\Enum\BuiltInRole;
use App\Model\Rule\LastAdministratorRule;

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
        private readonly LastAdministratorRule $rule,
    )
    {
    }

    /**
     * To be asked with the user as he is now, before the change is written into the entity.
     */
    public function isLast(UserEntity $user) : bool
    {
        $names = [];

        foreach ($user->roles as $role) {
            $names[] = $role->name;
        }

        return $this->rule
            ->isLast(
                $this->rule->isAdministrator($names),
                $user->isActive,
                function () use ($user) : int {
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

                    return (int) $others;
                },
            );
    }
}
