<?php declare(strict_types=1);

namespace App\UI\Admin\User\List;

use App\Core\Attribute\RequiresPermission;
use App\Model\Enum\AccessResource;
use Contributte\Datagrid\Datagrid;
use Nette\Application\UI\Presenter;

#[RequiresPermission(AccessResource::Users)]
class ListPresenter extends Presenter
{
    public function __construct(
        private readonly UserDataGrid         $userDataGrid,
    )
    {
        parent::__construct();
    }

    protected function createComponentGrid() : Datagrid
    {
        return $this->userDataGrid->createGrid();
    }
}
