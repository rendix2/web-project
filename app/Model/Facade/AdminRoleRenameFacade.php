<?php declare(strict_types=1);

namespace App\Model\Facade;

use App\Database\EntityManagerDecorator;
use App\Forms\Mapper\RoleFormMapper;
use App\Model\Entity\RoleEntity;
use App\Model\Enum\AdminRoleResult;
use App\Model\Rule\ProtectedRoleRule;
use App\UI\Admin\Role\Edit\EditRoleValues;
use Doctrine\DBAL\Exception as DbalException;

/**
 * An administrator renames a role; the protected role keeps its name (`ProtectedRoleRule`), the form of the role and the quick edit of the
 * list both come here.
 */
class AdminRoleRenameFacade
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly RoleFormMapper $roleFormMapper,
        private readonly ProtectedRoleRule $protectedRoles,
    )
    {
    }

    /**
     * @throws DbalException the role could not be saved (a taken name)
     */
    public function rename(RoleEntity $roleEntity, EditRoleValues $values) : AdminRoleResult
    {
        return $this->em
            ->wrapInTransaction(
                function () use ($roleEntity, $values) : AdminRoleResult {
                    if (!$this->protectedRoles->mayRename($roleEntity->name, $values->name)) {
                        return AdminRoleResult::Protected;
                    }

                    $this->roleFormMapper->apply($values, $roleEntity);
                    $this->em->persist($roleEntity);

                    return AdminRoleResult::Done;
                }
            );
    }
}
