<?php declare(strict_types=1);

namespace Tests\Regression\Grid;

use App\Model\Entity\UserEntity;
use App\UI\Admin\LoginHistory\List\LoginHistoryGrid;
use App\UI\Admin\Role\List\RoleDataGrid as RoleListGrid;
use App\UI\Admin\User\Edit\EmailDataGridFactory;
use App\UI\Admin\User\Edit\LoginGridFactory;
use App\UI\Admin\User\Edit\PasswordHistoryGridFactory;
use App\UI\Admin\User\Edit\RoleDataGridFactory as UserRoleGridFactory;
use App\UI\Admin\User\List\UserDataGrid;
use Tests\Support\RegressionTester;

/**
 * A grid service builds a NEW datagrid in every createGrid().
 *
 * Symptom: the second createGrid() in one container (the second request of a test, a forward) failed: "There is already column at key [id] defined" / "Please set datagrid primary key before setting datasource".
 * Cause: the datagrid was made once in the constructor of the shared service, so the second createGrid() added the columns to the first grid again.
 * Fix: every createGrid() builds a new grid.
 * Found: 2026-11-18 (by the in-process page tests)
 * Fails without the fix: createGrid() would return the same grid twice (asserted with assertNotSame); not re-run against the old code.
 */
class EveryCreateBuildsANewGridCest
{
    public function everyCreateGridBuildsNewGrid(RegressionTester $I) : void
    {
        $user = $I->em()->getRepository(UserEntity::class)->findOneByUsername('TestUsername');
        $I->assertNotNull($user);

        $grids = [
            $I->grabService(UserDataGrid::class),
            $I->grabService(LoginHistoryGrid::class),
            $I->grabService(RoleListGrid::class),
            $I->grabService(UserRoleGridFactory::class)->create($user),
            $I->grabService(EmailDataGridFactory::class)->create($user),
            $I->grabService(PasswordHistoryGridFactory::class)->create($user),
            $I->grabService(LoginGridFactory::class)->create($user),
        ];

        foreach ($grids as $service) {
            $first = $service->createGrid();
            $second = $service->createGrid();

            $I->assertNotSame($first, $second, $service::class . ' returned the same grid twice.');
            $I->assertSame(array_keys($first->getColumns()), array_keys($second->getColumns()), $service::class);
        }
    }
}
