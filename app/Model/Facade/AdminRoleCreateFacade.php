<?php declare(strict_types=1);

namespace App\Model\Facade;

use App\Database\EntityManagerDecorator;
use App\Forms\Mapper\RoleFormMapper;
use App\Model\Entity\RoleEntity;
use App\UI\Admin\Role\Create\CreateRoleValues;
use Doctrine\DBAL\Exception as DbalException;

/**
 * An administrator makes a role.
 */
class AdminRoleCreateFacade
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly RoleFormMapper $roleFormMapper,
    )
    {
    }

    /**
     * @throws DbalException the role could not be saved (a taken name)
     */
    public function create(CreateRoleValues $values) : RoleEntity
    {
        return $this->em
            ->wrapInTransaction(
                function () use ($values) : RoleEntity {
                    $roleEntity = $this->roleFormMapper->apply($values);

                    $this->em->persist($roleEntity);

                    return $roleEntity;
                }
            );
    }
}
