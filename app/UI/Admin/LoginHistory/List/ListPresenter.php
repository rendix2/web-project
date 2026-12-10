<?php declare(strict_types=1);

namespace App\UI\Admin\LoginHistory\List;

use App\Core\Attribute\RequiresPermission;
use App\Model\Enum\AccessResource;
use Contributte\Datagrid\Datagrid;
use Nette\Application\UI\Presenter;

/**
 * @package App\UI\Admin\LoginHistory\List
 */
#[RequiresPermission(AccessResource::Users)]
class ListPresenter extends Presenter
{
    public function __construct(
        private readonly LoginHistoryGrid $loginHistoryGrid,
    )
    {
        parent::__construct();
    }

    protected function createComponentGrid() : Datagrid
    {
        return $this->loginHistoryGrid->createGrid();
    }
}
