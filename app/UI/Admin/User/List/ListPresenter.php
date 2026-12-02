<?php declare(strict_types=1);

namespace App\UI\Admin\User\List;

use App\Core\Attribute\RequiresRole;
use Contributte\Datagrid\Datagrid;
use Nette\Application\UI\Presenter;

#[RequiresRole('Admin')]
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
        return $this->userDataGrid->create();
    }
}
