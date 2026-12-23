<?php declare(strict_types=1);

namespace Tests\Unit\Forms\Mapper;

use App\Forms\Mapper\RoleFormMapper;
use App\Model\Entity\RoleEntity;
use App\Service\SystemClock;
use App\UI\Admin\Role\Create\CreateRoleValues;
use App\UI\Admin\Role\Edit\EditRoleValues;
use App\UI\Admin\Role\List\RoleInlineEditValues;
use DateTimeImmutable;
use Tests\Support\Unit\DefaultsContainer;
use Tests\Support\UnitTester;

/**
 * The admin role forms <-> RoleEntity. No database, no form: a recording container and plain entities.
 */
class RoleFormMapperCest
{
    public function aRoleIsFilled(UnitTester $I) : void
    {
        $role = new RoleEntity(new DateTimeImmutable());
        $role->name = 'Admin';

        $container = new DefaultsContainer();
        new RoleFormMapper(new SystemClock())->fill($container, $role);

        $I->assertSame(['name' => 'Admin'], $container->defaults);
    }

    public function anEditWritesTheNameOntoTheRole(UnitTester $I) : void
    {
        $role = new RoleEntity(new DateTimeImmutable());
        $role->name = 'Old';
        $role->description = 'kept';

        $values = new EditRoleValues();
        $values->name = 'New';

        $I->assertSame($role, new RoleFormMapper(new SystemClock())->apply($values, $role));
        $I->assertSame('New', $role->name);
        $I->assertSame('kept', $role->description, 'The form has no description: it is left alone.');
    }

    public function createBuildsNewRoleWithAnEmptyDescription(UnitTester $I) : void
    {
        $values = new CreateRoleValues();
        $values->name = 'Editor';

        $role = new RoleFormMapper(new SystemClock())->apply($values);

        $I->assertSame('Editor', $role->name);
        // the column is NOT NULL and the form has no description: the create form used to fail on it
        $I->assertSame('', $role->description);
    }

    public function theInlineEditIsTheEditFormOfTheSameName(UnitTester $I) : void
    {
        $inline = new RoleInlineEditValues();
        $inline->name = 'Editor';

        $edit = new RoleFormMapper(new SystemClock())->edit($inline);

        $I->assertInstanceOf(EditRoleValues::class, $edit);
        $I->assertSame('Editor', $edit->name);
    }
}
