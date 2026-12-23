<?php declare(strict_types=1);

namespace App\Forms\Mapper;

use App\Model\Entity\RoleEntity;
use App\UI\Admin\Role\Create\CreateRoleValues;
use App\UI\Admin\Role\Edit\EditRoleValues;
use App\UI\Admin\Role\List\RoleInlineEditValues;
use Nette\Forms\Container;
use Psr\Clock\ClockInterface;

/**
 * The admin role forms (create + edit + the inline edit of the list, which has the same field) <-> RoleEntity, written out field by field.
 */
class RoleFormMapper
{
    public function __construct(
        private readonly ClockInterface $clock,
    )
    {
    }

    public function fill(Container $form, RoleEntity $role) : void
    {
        $form->setDefaults(
            [
                'name' => $role->name,
            ],
        );
    }

    /**
     * The inline edit of the list has the same one field as the edit form: its values as the values of the edit form (the facade renames).
     */
    public function edit(RoleInlineEditValues $values) : EditRoleValues
    {
        $edit = new EditRoleValues();
        $edit->name = $values->name;

        return $edit;
    }

    /**
     * Writes the submitted values onto the role (a new one when none is given).
     */
    public function apply(CreateRoleValues|EditRoleValues $values, ?RoleEntity $role = null) : RoleEntity
    {
        $role ??= new RoleEntity($this->clock->now());
        $role->name = $values->name;

        return $role;
    }
}
