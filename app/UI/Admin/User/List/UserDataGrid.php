<?php declare(strict_types=1);

namespace App\UI\Admin\User\List;

use App\Core\SignedInUser;
use App\Database\EntityManagerDecorator;
use App\Forms\UsernameFormControl;
use App\Forms\UsernameFormControlFactory;
use App\Model\Entity\UserEntity;
use App\Model\Enum\AccountDeletionResult;
use App\Model\Enum\AdminUserUpdateResult;
use App\Model\Enum\FlashType;
use App\Model\Facade\AccountDeletionFacade;
use App\Model\Facade\AdminUserUpdateFacade;
use App\Model\Rule\FullNameRule;
use App\UI\Admin\User\Edit\EditUserValues;
use App\UI\Grid\IdFilterCondition;
use App\UI\Grid\SecuredDatagrid;
use Contributte\Datagrid\Column\Action\Confirmation\CallbackConfirmation;
use Contributte\Datagrid\Datagrid;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\ORM\QueryBuilder;
use Nette\Forms\Container;
use Nette\Localization\Translator;
use Psr\Clock\ClockInterface;
use Ramsey\Uuid\Uuid;
use stdClass;
use Stringable;
use Throwable;
use Tracy\ILogger;

class UserDataGrid
{
    private SecuredDatagrid $grid;

    public function __construct(
        private readonly SignedInUser $signedInUser,
        private readonly ClockInterface $clock,
        private readonly EntityManagerDecorator     $em,
        private readonly Translator                 $translator,
        private readonly UsernameFormControlFactory $usernameFormControlFactory,
        private readonly ILogger                    $logger,
        private readonly AdminUserUpdateFacade      $updateFacade,
        private readonly AccountDeletionFacade      $accountDeletion,
        private readonly FullNameRule               $fullNames,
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
            ->getRepository(UserEntity::class)
            ->createQueryBuilder('_user');
    }

    private function createColumns() : void
    {
        $this->grid->setPrimaryKey('uuid');
        $this->grid->setDefaultPerPage(10);
        $this->grid->setTranslator($this->translator);
        $this->grid->setColumnsHideable();
        $this->grid->setDataSource($this->createDataSource());
        // without it the rows go by the primary key of the grid, a random uuid: another order in every database
        $this->grid->setDefaultSort(['id' => 'ASC']);

        $this->grid
            ->addColumnNumber('id', 'admin-user-list.id.name')
            ->setDefaultHide(true)
            ->setSortable(true)
            ->setFilterText()
            ->setCondition(new IdFilterCondition('_user.id'))
            ->setPlaceholder('admin-user-list.id.search');

        $this->grid
            ->addColumnText('fullName', 'admin-user-list.fullName.name')
            ->setRenderer(
                fn (UserEntity $userEntity) : string => $userEntity->name . ' ' . $userEntity->surname
            )
            ->setSortable(true)
            ->setSortableCallback(
                function (QueryBuilder $queryBuilder, array $sort) : void {
                    $queryBuilder->orderBy('_user.surname', $sort['fullName'] === 'DESC' ? 'DESC' : 'ASC')
                        ->addOrderBy('_user.name', $sort['fullName'] === 'DESC' ? 'DESC' : 'ASC');
                }
            )
            ->setFilterText()
            ->setCondition(
                function (QueryBuilder $queryBuilder, mixed $fullName) : void {
                    $queryBuilder->andWhere(
                        $queryBuilder->expr()
                            ->orX(
                                $queryBuilder->expr()->eq('CONTAINS_TEXT(_user.name, :fullName)', 'true'),
                                $queryBuilder->expr()->eq('CONTAINS_TEXT(_user.surname, :fullName)', 'true'),
                                $queryBuilder->expr()->eq('CONTAINS_TEXT(CONCAT(_user.name, \' \', _user.surname), :fullName)', 'true'),
                                $queryBuilder->expr()->eq('CONTAINS_TEXT(CONCAT(_user.surname, \' \', _user.name), :fullName)', 'true'),
                            )
                    )
                        ->setParameter('fullName', $fullName);
                }
            )
            ->setPlaceholder('admin-user-list.fullName.search');

        $this->grid
            ->addColumnText('username', 'admin-user-list.userName.name')
            ->setSortable(true)
            ->setFilterText()
            ->setPlaceholder('admin-user-list.userName.search');

        $this->grid
            ->addColumnText('email', 'admin-user-list.email.name')
            ->setSortable(true)
            ->setFilterText()
            ->setPlaceholder('admin-user-list.email.search');

        $this->grid
            ->addColumnText('isActive', 'admin-user-list.isActive.name')
            ->setSortable()
            ->setReplacement(
                [
                    0 => $this->translator->translate('messages.no'),
                    1 => $this->translator->translate('messages.yes'),
                ]
            )
            ->setFilterSelect(
                [
                    0 => $this->translator->translate('messages.no'),
                    1 => $this->translator->translate('messages.yes'),
                ]
            )
            ->setPrompt(
                (string) $this->translator
                    ->translate('messages.select'),
            );
    }

    private function createActions() : void
    {
        $this->grid
            ->addAction('edit', 'admin-user-list.edit.name', ':Admin:User:Edit:default')
            ->setTitle('admin-user-list.edit.title')
            ->setIcon('edit');

        $onClick = function (string $uuid) : void {
            /**
             * @var ?UserEntity $userEntity
             */
            $userEntity = $this->em
                ->getRepository(UserEntity::class)
                ->findOneBy(
                    [
                        'uuid' => $uuid,
                    ]
                );

            if ($userEntity === null) {
                $this->grid->getPresenter()->error('user not found');
            }

            try {
                // the same facade as the deleting of the own account: it also removes what only names the account by e-mail or user name
                $result = $this->accountDeletion->delete($userEntity);

                if ($result === AccountDeletionResult::LastAdministrator) {
                    $this->flash(FlashType::Danger, $this->translator->translate('admin-user-edit.lastAdministrator'));

                    return;
                }

                $flash = new stdClass();
                $flash->place = 'general';
                $flash->type = FlashType::Success;
                $flash->message = $this->translator->translate('admin-user-list.delete.success', ['username' => $userEntity->username]);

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
            ->addActionCallback('delete', 'admin-user-list.delete.name')
            ->setConfirmation(
                new CallbackConfirmation(
                    function (UserEntity $userEntity) : string {
                        return (string) $this->translator
                            ->translate(
                                'admin-user-list.delete.confirm',
                                ['username' => $userEntity->username],
                            );
                    },
                )
            )
            ->setClass('btn btn-sm btn-danger ajax')
            ->setTitle('admin-user-list.delete.title')
            ->setIcon('trash')
            ->onClick[] = $onClick;

        $allowDelete = fn (UserEntity $userEntity) : bool => $userEntity->id !== $this->signedInUser->id();

        $this->grid->allowRowsAction('delete', $allowDelete);
    }

    private function createInlineEdit() : void
    {
        $inlineEdit = $this->grid
            ->addInlineEdit()
            ->setText(
                (string) $this->translator
                    ->translate('admin-user-list.edit.inline.name'),
            )
            ->setTitle('admin-user-list.edit.inline.title');

        $setDefaultsCallback = function (Container $container, UserEntity $userEntity) : void {
            $usernameControl = $container->getComponent('username');

            if ($usernameControl instanceof UsernameFormControl) {
                $usernameControl->setExcludeUserId($userEntity->id);
            }

            $container->setDefaults(
                [
                    'fullName' => $userEntity->name . ' ' . $userEntity->surname,
                    'username' => $userEntity->username,
                    'isActive' => (int) $userEntity->isActive,
                ]
            );
        };

        $onSubmitEdit = function (string $uuid, UserInlineEditValues $values) : void {
            $fullName = $this->fullNames->split($values->fullName);

            if ($fullName === null) {
                $this->flash(FlashType::Danger, $this->translator->translate('admin-user-list.form.fullName.noSpace'));

                return;
            }

            $edit = new EditUserValues();
            $edit->name = $fullName['name'];
            $edit->surname = $fullName['surname'];
            $edit->username = $values->username;
            $edit->isActive = (bool) $values->isActive;

            try {
                $result = $this->updateFacade->update($uuid, $edit);
            } catch (Throwable $exception) {
                $this->logger->log($exception, ILogger::EXCEPTION);
                $this->flash(FlashType::Danger, $this->translator->translate('messages.operationFailed'));

                return;
            }

            if ($result === AdminUserUpdateResult::LastAdministrator) {
                $this->flash(FlashType::Danger, $this->translator->translate('admin-user-edit.lastAdministrator'));

                return;
            }

            $this->flash(FlashType::Success, $this->translator->translate('admin-user-list.edit.success', ['username' => $edit->username]));
            $this->grid->reload();
        };

        $inlineEdit->onControlAdd[] = function (Container $container) : void {
            $container->setMappedType(UserInlineEditValues::class);

            $inlineEditPost = $this->grid->getPresenter()->getHttpRequest()->getPost('inline_edit');
            $uuid = is_array($inlineEditPost) ? ($inlineEditPost['_id'] ?? null) : null;
            $userId = null;

            // straight from the request: a malformed uuid never reaches Doctrine (ValueNotConvertible, a 500); SecuredDatagrid
            // answers the submit with a 404 right after the form is built
            if (is_string($uuid) && Uuid::isValid($uuid)) {
                $user = $this->em
                    ->getRepository(UserEntity::class)
                    ->findOneBy(
                        [
                            'uuid' => $uuid,
                        ]
                    );

                if ($user !== null) {
                    $userId = $user->id;
                }
            }

            $username = $this->usernameFormControlFactory->create('Username');

            if ($userId !== null) {
                $username->setExcludeUserId($userId);
            }

            $container->addText('fullName')
                ->setMaxLength(512)
                ->setRequired();

            $container->addComponent($username, 'username');

            $container->addSelect(
                'isActive',
                items: [
                    0 => (string) $this->translator->translate('messages.no'),
                    1 => (string) $this->translator->translate('messages.yes'),
                ]
            )
                ->setPrompt(
                    (string) $this->translator
                        ->translate('messages.select'),
                )
                // the empty prompt is no answer: it is `null`, which reads as "not active" and used to switch the account off
                ->setRequired();
        };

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
