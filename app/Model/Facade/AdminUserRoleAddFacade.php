<?php declare(strict_types=1);

namespace App\Model\Facade;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\AdminUserRoleResult;
use Doctrine\DBAL\Exception as DbalException;
use Psr\Clock\ClockInterface;

/**
 * An administrator gives an account a role. A role never takes the last administrator away, so there is nothing to refuse.
 */
class AdminUserRoleAddFacade
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly ClockInterface $clock,
    )
    {
    }

    /**
     * @throws DbalException
     */
    public function add(UserEntity $userEntity, RoleEntity $roleEntity) : AdminUserRoleResult
    {
        return $this->em
            ->wrapInTransaction(
                function () use ($userEntity, $roleEntity) : AdminUserRoleResult {
                    $userEntity->addRoleEntity($roleEntity);
                    $userEntity->updatedAt = $this->clock->now();

                    $this->em->persist($userEntity);

                    return AdminUserRoleResult::Changed;
                }
            );
    }
}
