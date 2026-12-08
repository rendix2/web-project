<?php declare(strict_types=1);

namespace App\UI\Admin\User\Edit;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\BuiltInRole;
use App\Model\Enum\FlashType;
use App\Service\LastAdministratorService;
use App\UI\Grid\IdFilterCondition;
use App\UI\Grid\SecuredDatagrid;
use Contributte\Datagrid\Datagrid;
use DateTimeImmutable;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\ORM\QueryBuilder;
use Nette\Localization\Translator;
use stdClass;
use Tracy\ILogger;

class RoleDataGrid
{
    private SecuredDatagrid $grid;

    private UserEntity $userEntity;

    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly Translator             $translator,
        private readonly ILogger                $logger,
        private readonly LastAdministratorService $administrators,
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
                function (QueryBuilder $queryBuilder, $role) : void {
                    $queryBuilder->andWhere('REGEXP(_role.name, :roleName) = true')
                        ->setParameter('roleName', $role);
                }
            )
            ->setPlaceholder('admin-user-edit.roleGrid.role.search');
    }

    private function createActions() : void
    {
        $addRole = function (string $roleId) : void {
            /**
             * @var ?RoleEntity $roleEntity
             */
            $roleEntity = $this->em
                ->getRepository(RoleEntity::class)
                ->findOneBy(
                    [
                        'id' => $roleId,
                    ]
                );

            if ($roleEntity === null) {
                $this->grid->error('role not found');
            }

            $this->userEntity->addRoleEntity($roleEntity);
            $this->userEntity->updatedAt = new DateTimeImmutable();

            try {
                $this->em->persist($this->userEntity);
                $this->em->flush();

                $flash = new stdClass();
                $flash->place = 'general';
                $flash->type = FlashType::Success;
                $flash->message = $this->translator->translate('admin-user-edit.roleGrid.role.added');

                $this->grid->getPresenter()->flashMessage($flash);
                $this->grid->getPresenter()->redrawControl('flashes');
                $this->grid->reload();
            } catch (DbalException $exception) {
                $this->logger->log($exception, ILogger::EXCEPTION);
                $flash = new stdClass();
                $flash->place = 'general';
                $flash->type = FlashType::Danger;
                $flash->message = $this->translator->translate('messages.operationFailed');

                $this->grid->getPresenter()->flashMessage($flash);
                $this->grid->getPresenter()->redrawControl('flashes');
            }
        };

        $this->grid
            ->addActionCallback('addRole', 'admin-user-edit.roleGrid.addRole')
            ->setIcon('plus')
            ->onClick[] = $addRole;

        $this->grid->allowRowsAction(
            'addRole',
            fn (RoleEntity $roleEntity) : bool => !$this->userEntity->roles->contains($roleEntity)
        );

        $closure = function (string $roleId) : void {
            /**
             * @var ?RoleEntity $roleEntity
             */
            $roleEntity = $this->em
                ->getRepository(RoleEntity::class)
                ->findOneBy(
                    [
                        'id' => $roleId,
                    ]
                );

            if ($roleEntity === null) {
                $this->grid->error('role not found');
            }

            if ($roleEntity->name === BuiltInRole::Admin->value && $this->administrators->isLast($this->userEntity)) {
                $flash = new stdClass();
                $flash->place = 'general';
                $flash->type = FlashType::Danger;
                $flash->message = $this->translator->translate('admin-user-edit.lastAdministrator');

                $this->grid->getPresenter()->flashMessage($flash);
                $this->grid->getPresenter()->redrawControl('flashes');

                return;
            }

            $this->userEntity->removeRoleEntity($roleEntity);
            $this->userEntity->updatedAt = new DateTimeImmutable();

            try {
                $this->em->persist($this->userEntity);
                $this->em->flush();

                $flash = new stdClass();
                $flash->place = 'general';
                $flash->type = FlashType::Success;
                $flash->message = $this->translator->translate('admin-user-edit.roleGrid.role.removed');

                $this->grid->getPresenter()->flashMessage($flash);
                $this->grid->getPresenter()->redrawControl('flashes');
                $this->grid->reload();
            } catch (DbalException $exception) {
                $this->logger->log($exception, ILogger::EXCEPTION);
                $flash = new stdClass();
                $flash->place = 'general';
                $flash->type = FlashType::Danger;
                $flash->message = $this->translator->translate('messages.operationFailed');

                $this->grid->getPresenter()->flashMessage($flash);
                $this->grid->getPresenter()->redrawControl('flashes');
            }
        };
        $removeRole = $closure;

        $this->grid
            ->addActionCallback('deleteRole', 'admin-user-edit.roleGrid.removeRole')
            ->setClass('btn btn-sm btn-danger')
            ->setIcon('trash')
            ->onClick[] = $removeRole;

        $this->grid->allowRowsAction(
            'deleteRole',
            fn (RoleEntity $roleEntity) : bool => $this->userEntity->roles->contains($roleEntity)
        );
    }
}
