<?php declare(strict_types=1);

namespace App\UI\Admin\Role\List;

use App\Core\Attribute\RequiresPermission;
use App\Model\Enum\AccessResource;
use Contributte\Datagrid\Datagrid;
use Nette\Application\UI\Presenter;

/**
 * class ListPresenter
 *
 * @package App\UI\Admin\Role\List
 */
#[RequiresPermission(AccessResource::Roles)]
class ListPresenter extends Presenter
{
    public function __construct(
        private readonly RoleDataGrid         $roleDataGrid,
    )
    {
        parent::__construct();
    }

    protected function createComponentGrid() : Datagrid
    {
        return $this->roleDataGrid->createGrid();
    }
}
