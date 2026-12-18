<?php declare(strict_types=1);

namespace App\UI\Admin\User\Edit;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\AdminUserRoleResult;
use App\Model\Enum\FlashType;
use App\Model\Facade\AdminUserRoleAddFacade;
use App\Model\Facade\AdminUserRoleRemoveFacade;
use App\Service\RoleLookupService;
use App\UI\Grid\IdFilterCondition;
use App\UI\Grid\SecuredDatagrid;
use Contributte\Datagrid\Datagrid;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\ORM\QueryBuilder;
use Nette\Localization\Translator;
use stdClass;
use Stringable;
use Tracy\ILogger;

class RoleDataGrid
{
    private SecuredDatagrid $grid;

    private UserEntity $userEntity;

    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly Translator             $translator,
        private readonly ILogger                $logger,
        private readonly RoleLookupService $roles,
        private readonly AdminUserRoleAddFacade $addFacade,
        private readonly AdminUserRoleRemoveFacade $removeFacade,
    )
    {
        $this->grid = new SecuredDatagrid();
    }

    public function setUserEntity(UserEntity $userEntity) : RoleDataGrid
    {
        $this->userEntity = $userEntity;

        return $this;
    }

    public function create() : Datagrid
    {
        // a new grid for every create(): the service is shared in the container, a second create() (a second request of the same
        // container, a forward) added the columns to the first grid again ("There is already column at key [id] defined")
        $this->grid = new SecuredDatagrid();

        $this->createColumns();
        $this->createActions();

        return $this->grid;
    }

    private function createDataSource() : QueryBuilder
    {
        return $this->em
            ->getRepository(RoleEntity::class)
            ->createQueryBuilder('_role');
    }

    private function createColumns() : void
    {
        $this->grid->setDataSource($this->createDataSource());
        $this->grid->setDefaultPerPage(10);
        $this->grid->setTranslator($this->translator);
        $this->grid->setColumnsHideable();

        $this->grid
            ->addColumnNumber('id', 'admin-user-edit.roleGrid.role.id')
            ->setDefaultHide(true)
            ->setSortable(true)
            ->setFilterText()
            ->setCondition(new IdFilterCondition('_role.id'))
            ->setPlaceholder('admin-user-list.id.search');

        $this->grid
            ->addColumnText('name', 'admin-user-edit.roleGrid.role.name')
            ->setRenderer(
                fn (RoleEntity $roleEntity) : string => $roleEntity->name
            )
            ->setSortable(true)
            ->setSortableCallback(
                function (QueryBuilder $queryBuilder, array $sort) : void {
                    $queryBuilder->orderBy('_role.name', $sort['name'] === 'DESC' ? 'DESC' : 'ASC');
                }
            )
            ->setFilterText()
            ->setCondition(
                function (QueryBuilder $queryBuilder, mixed $role) : void {
                    $queryBuilder->andWhere('CONTAINS_TEXT(_role.name, :roleName) = true')
                        ->setParameter('roleName', $role);
                }
            )
            ->setPlaceholder('admin-user-edit.roleGrid.role.search');
    }

    private function createActions() : void
    {
        $addRole = function (string $roleId) : void {
            $roleEntity = $this->roles->byId($roleId);

            if ($roleEntity === null) {
                $this->grid->error('role not found');
            }

            try {
                $this->addFacade->add($this->userEntity, $roleEntity);
            } catch (DbalException $exception) {
                $this->logger->log($exception, ILogger::EXCEPTION);
                $this->flash(FlashType::Danger, $this->translator->translate('messages.operationFailed'));

                return;
            }

            $this->flash(FlashType::Success, $this->translator->translate('admin-user-edit.roleGrid.role.added'));
            $this->grid->reload();
        };

        $this->grid
            ->addActionCallback('addRole', 'admin-user-edit.roleGrid.addRole')
            ->setIcon('plus')
            ->onClick[] = $addRole;

        $this->grid
            ->allowRowsAction(
                'addRole',
                fn (RoleEntity $roleEntity) : bool => !$this->userEntity->roles->contains($roleEntity)
            );

        $removeRole = function (string $roleId) : void {
            $roleEntity = $this->roles->byId($roleId);

            if ($roleEntity === null) {
                $this->grid->error('role not found');
            }

            try {
                $result = $this->removeFacade->remove($this->userEntity, $roleEntity);
            } catch (DbalException $exception) {
                $this->logger->log($exception, ILogger::EXCEPTION);
                $this->flash(FlashType::Danger, $this->translator->translate('messages.operationFailed'));

                return;
            }

            if ($result === AdminUserRoleResult::LastAdministrator) {
                $this->flash(FlashType::Danger, $this->translator->translate('admin-user-edit.lastAdministrator'));

                return;
            }

            $this->flash(FlashType::Success, $this->translator->translate('admin-user-edit.roleGrid.role.removed'));
            $this->grid->reload();
        };

        $this->grid
            ->addActionCallback('deleteRole', 'admin-user-edit.roleGrid.removeRole')
            ->setClass('btn btn-sm btn-danger')
            ->setIcon('trash')
            ->onClick[] = $removeRole;

        $this->grid
            ->allowRowsAction(
                'deleteRole',
                fn (RoleEntity $roleEntity) : bool => $this->userEntity->roles->contains($roleEntity)
            );
    }

    private function flash(FlashType $type, string|Stringable $message) : void
    {
        $flash = new stdClass();
        $flash->place = 'general';
        $flash->type = $type;
        $flash->message = $message;

        $this->grid->getPresenter()->flashMessage($flash);
        $this->grid->getPresenter()->redrawControl('flashes');
    }
}
