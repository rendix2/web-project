<?php declare(strict_types=1);

namespace App\Model\Facade;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\RoleEntity;
use App\Model\Enum\AdminRoleResult;
use App\Model\Rule\ProtectedRoleRule;
use Doctrine\DBAL\Exception as DbalException;

/**
 * An administrator deletes a role; the protected role stays (`ProtectedRoleRule`).
 */
class AdminRoleDeleteFacade
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly ProtectedRoleRule $protectedRoles,
    )
    {
    }

    /**
     * @throws DbalException
     */
    public function delete(RoleEntity $roleEntity) : AdminRoleResult
    {
        return $this->em
            ->wrapInTransaction(
                function () use ($roleEntity) : AdminRoleResult {
                    if ($this->protectedRoles->isProtected($roleEntity->name)) {
                        return AdminRoleResult::Protected;
                    }

                    $this->em->remove($roleEntity);

                    return AdminRoleResult::Done;
                }
            );
    }
}
