<?php declare(strict_types=1);

namespace App\Model\Facade;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\AdminUserRoleResult;
use App\Model\Rule\LastAdministratorRule;
use App\Service\LastAdministratorService;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\LockMode;
use Psr\Clock\ClockInterface;

/**
 * An administrator takes a role from an account. The role Admin is not taken from the last active administrator: asked BEFORE the account is
 * touched, here and not in each caller.
 */
class AdminUserRoleRemoveFacade
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly ClockInterface $clock,
        private readonly LastAdministratorService $administrators,
        private readonly LastAdministratorRule $rule,
    )
    {
    }

    /**
     * @throws DbalException
     */
    public function remove(UserEntity $userEntity, RoleEntity $roleEntity) : AdminUserRoleResult
    {
        return $this->em
            ->wrapInTransaction(
                function () use ($userEntity, $roleEntity) : AdminUserRoleResult {
                    if ($this->rule->isAdministrator([$roleEntity->name]) && $this->administrators->isLast($userEntity)) {
                        return AdminUserRoleResult::LastAdministrator;
                    }

                    // the roles as they are now, under the lock of the account (after the one of the role Admin)
                    $this->em->refresh($userEntity, LockMode::PESSIMISTIC_WRITE);
                    $this->em->refresh($roleEntity);

                    $userEntity->removeRoleEntity($roleEntity);
                    $userEntity->updatedAt = $this->clock->now();

                    $this->em->persist($userEntity);

                    return AdminUserRoleResult::Changed;
                }
            );
    }
}
