<?php declare(strict_types=1);

namespace App\UI\Admin\Role\List;

use App\Database\EntityManagerDecorator;
use App\Forms\Mapper\RoleFormMapper;
use App\Model\Entity\RoleEntity;
use App\Model\Enum\AdminRoleResult;
use App\Model\Enum\FlashType;
use App\Model\Facade\AdminRoleDeleteFacade;
use App\Model\Facade\AdminRoleRenameFacade;
use App\Model\Rule\ProtectedRoleRule;
use App\Service\RoleLookupService;
use App\UI\Grid\IdFilterCondition;
use App\UI\Grid\SecuredDatagrid;
use Contributte\Datagrid\Column\Action\Confirmation\CallbackConfirmation;
use Contributte\Datagrid\Datagrid;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\QueryBuilder;
use Nette\Forms\Container;
use Nette\Forms\Form;
use Nette\Localization\Translator;
use stdClass;
use Stringable;
use Tracy\ILogger;

/**
 * class RoleGrid
 *
 * @package App\UI\Admin\Role\List
 */
class RoleDataGrid
{
    private SecuredDatagrid $grid;

    public function __construct(
        private readonly EntityManagerDecorator     $em,
        private readonly Translator                 $translator,
        private readonly ILogger                    $logger,
        private readonly RoleLookupService          $roles,
        private readonly AdminRoleDeleteFacade      $deleteFacade,
        private readonly AdminRoleRenameFacade      $renameFacade,
        private readonly ProtectedRoleRule          $protectedRoles,
        private readonly RoleFormMapper             $mapper,
    )
    {
        $this->grid = new SecuredDatagrid();
    }

    public function createGrid() : Datagrid
    {
        // a new grid for every create(): the service is shared in the container, a second create() (a second request of the same
        // container, a forward) added the columns to the first grid again ("There is already column at key [id] defined")
        $this->grid = new SecuredDatagrid();

        $this->createColumns();
        $this->createActions();
        $this->createInlineEdit();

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
        $this->grid->setPrimaryKey('id');
        $this->grid->setDefaultPerPage(10);
        $this->grid->setTranslator($this->translator);
        $this->grid->setColumnsHideable();
        $this->grid->setDataSource($this->createDataSource());

        $this->grid
            ->addColumnNumber('id', 'admin-role-list.id.name')
            ->setDefaultHide(true)
            ->setSortable(true)
            ->setFilterText()
            ->setCondition(new IdFilterCondition('_role.id'))
            ->setPlaceholder('admin-role-list.id.search');

        $this->grid
            ->addColumnText('name', 'admin-role-list.name.name')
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
                function (QueryBuilder $queryBuilder, mixed $name) : void {
                    $queryBuilder->andWhere('CONTAINS_TEXT(_role.name, :roleName) = true')
                        ->setParameter('roleName', $name);
                }
            )
            ->setPlaceholder('admin-role-list.name.search');
    }

    private function createActions() : void
    {
        $this->grid
            ->addAction('edit', 'admin-role-list.edit.name', ':Admin:Role:Edit:default')
            ->setTitle('admin-role-list.edit.title')
            ->setIcon('edit');

        $onClick = function (string $id) : void {
            $roleEntity = $this->roles->byId($id);

            if ($roleEntity === null) {
                $this->grid->getPresenter()->error('Role not found');
            }

            try {
                $result = $this->deleteFacade->delete($roleEntity);
            } catch (DbalException $exception) {
                $this->logger->log($exception, ILogger::EXCEPTION);
                $this->flash(FlashType::Danger, $this->translator->translate('messages.operationFailed'));

                return;
            }

            if ($result === AdminRoleResult::Protected) {
                $this->flash(FlashType::Danger, $this->translator->translate('messages.operationFailed'));

                return;
            }

            $this->flash(FlashType::Success, $this->translator->translate('admin-role-list.delete.success', ['name' => $roleEntity->name]));
            $this->grid->reload();
        };

        $this->grid
            ->addActionCallback('delete', 'admin-role-list.delete.name')
            ->setConfirmation(
                new CallbackConfirmation(
                    function (RoleEntity $roleEntity) : string {
                        return (string) $this->translator
                            ->translate(
                                'admin-role-list.delete.confirm',
                                ['name' => $roleEntity->name],
                            );
                    },
                )
            )
            ->setClass('btn btn-sm btn-danger ajax')
            ->setTitle('admin-role-list.delete.title')
            ->setIcon('trash')
            ->onClick[] = $onClick;

        // without the role Admin nobody is an administrator: it stays, under its name
        $this->grid->allowRowsAction('delete', fn (RoleEntity $roleEntity) : bool => !$this->protectedRoles->isProtected($roleEntity->name));
    }

    private function createInlineEdit() : void
    {
        $inlineEdit = $this->grid
            ->addInlineEdit()
            ->setText(
                (string) $this->translator
                    ->translate('admin-role-list.edit.inline.name'),
            )
            ->setTitle('admin-role-list.edit.inline.title');

        $setDefaultsCallback = function (Container $container, RoleEntity $roleEntity) : void {
            $this->mapper->fill($container, $roleEntity);
        };

        $onSubmitEdit = function (string $id, RoleInlineEditValues $values) : void {
            $roleEntity = $this->roles->byId($id);

            if ($roleEntity === null) {
                $this->grid->getPresenter()->error('Role not found');
            }

            $edit = $this->mapper->edit($values);

            try {
                $result = $this->renameFacade->rename($roleEntity, $edit);
            } catch (UniqueConstraintViolationException) {
                $this->flash(FlashType::Danger, $this->translator->translate('admin-role-edit.form.name.exists'));

                return;
            } catch (DbalException $exception) {
                $this->logger->log($exception, ILogger::EXCEPTION);
                $this->flash(FlashType::Danger, $this->translator->translate('messages.operationFailed'));

                return;
            }

            if ($result === AdminRoleResult::Protected) {
                $this->flash(FlashType::Danger, $this->translator->translate('admin-role-edit.adminRole'));

                return;
            }

            $this->flash(FlashType::Success, $this->translator->translate('admin-role-list.edit.success', ['name' => $roleEntity->name]));
        };

        $inlineEdit->onControlAdd[] = function (Container $container) : void {
            $container->setMappedType(RoleInlineEditValues::class);

            $container->addText('name')
                ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
                ->setRequired();
        };

        $this->grid->allowRowsInlineEdit(fn (RoleEntity $roleEntity) : bool => !$this->protectedRoles->isProtected($roleEntity->name));

        $inlineEdit->onSetDefaults[] = $setDefaultsCallback;
        $inlineEdit->onSubmit[] = $onSubmitEdit;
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
