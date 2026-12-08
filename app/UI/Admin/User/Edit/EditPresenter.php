<?php declare(strict_types=1);

namespace App\UI\Admin\User\Edit;

use App\Core\Attribute\RequiresPermission;
use App\Core\AutoLoginService;
use App\Database\EntityManagerDecorator;
use App\Forms\EmailFormControlFactory;
use App\Forms\IconBootstrapForm;
use App\Forms\Mapper\UserFormMapper;
use App\Forms\PasswordFormControlFactory;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Forms\UsernameFormControlFactory;
use App\Model\Entity\UserEntity;
use App\Model\Enum\AccessResource;
use App\Model\Enum\FlashType;
use App\Model\Facade\UserFacade;
use App\Service\LastAdministratorService;
use Contributte\Datagrid\Datagrid;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\Http\IResponse;
use Nette\Localization\Translator;
use stdClass;
use Throwable;
use Tracy\ILogger;

#[RequiresPermission(AccessResource::Users)]
class EditPresenter extends Presenter
{
    private UserEntity $userEntity;

    public function __construct(
        private readonly Translator                 $translator,
        private readonly EntityManagerDecorator     $em,
        private readonly RoleDataGrid               $roleDataGrid,
        private readonly EmailDataGrid              $emailDataGrid,
        private readonly PasswordHistoryGrid        $passwordHistoryGrid,
        private readonly LoginGrid                  $loginGrid,
        private readonly UsernameFormControlFactory $usernameFormControlFactory,
        private readonly EmailFormControlFactory    $emailFormControlFactory,
        private readonly PasswordFormControlFactory $passwordFormControlFactory,
        private readonly UserFacade                 $userFacade,
        private readonly UserFormMapper             $userFormMapper,
        private readonly AutoLoginService           $autoLoginService,
        private readonly LastAdministratorService   $administrators,
        private readonly ILogger                    $logger,
    )
    {
        parent::__construct();
    }

    public function actionDefault(string $uuid) : void
    {
        $userEntity = $this->em
            ->getRepository(UserEntity::class)
            ->findOneBy(
                [
                    'uuid' => $uuid,
                ]
            );

        if ($userEntity === null) {
            $this->error('User not found', IResponse::S404_NotFound);
        }

        $this->userEntity = $userEntity;

        $this->userFormMapper->fill($this['editForm'], $userEntity);
    }

    public function renderDefault(string $uuid) : void
    {
        $this->getTemplate()->userEntity = $this->userEntity;
    }

    public function createComponentEditForm() : IconBootstrapForm
    {
        $form = new IconBootstrapForm();

        $form->setTranslator($this->translator);
        $form->setAjax(true);

        $form->addText('name', 'admin-user-edit.form.name.label')
            ->setRequired('admin-user-edit.form.name.required')
            ->setMaxLength(512)
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-id-card');

        $form->addText('surname', 'admin-user-edit.form.surname.label')
            ->setRequired('admin-user-edit.form.surname.required')
            ->setMaxLength(512)
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-id-card');

        $usernameControl = $this->usernameFormControlFactory->create((string) $this->translator->translate('admin-user-edit.form.username.label'));
        $usernameControl->setExcludeUserId($this->userEntity->id);

        $form->addComponent($usernameControl, 'username');

        $emailControl = $this->emailFormControlFactory->create((string) $this->translator->translate('admin-user-edit.form.email.label'));
        $emailControl->setExcludeUserId($this->userEntity->id);

        $form->addComponent($emailControl, 'email');

        $form->addGroup('web-user-changePassword.form.header');

        $passwordControl = $this->passwordFormControlFactory->create((string) $this->translator->translate('admin-user-edit.form.password.label'));
        $passwordControl->setRequired(false);
        $passwordControl->setHistoryUser($this->userEntity);

        $form->addComponent($passwordControl, 'password');

        $form->addPassword('password2', 'admin-user-edit.form.password2.label')
            ->setOmitted()
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-lock')
            ->addConditionOn($passwordControl, Form::Filled, true)
            ->setRequired('admin-user-edit.form.password2.required')
            ->addRule(Form::MinLength, (string) $this->translator->translate('admin-user-edit.form.password2.ruleMinLength', ['minChars' => 8]), 8)
            ->addRule(Form::Equal, 'admin-user-edit.form.password2.ruleEqual', $passwordControl)
            ->endCondition();

        $form->addCheckbox('isActive', 'admin-user-edit.form.isActive.label');

        $form->addSubmit('send', 'admin-user-edit.form.submit.label')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-save');

        $form->onValidate[] = $this->editFormValidate(...);
        $form->onSuccess[] = $this->editFormSuccess(...);

        return $form;
    }

    public function editFormValidate(Form $form) : void
    {
        $values = $form->getUntrustedValues(EditUserValues::class);

        if (!$values->isActive && $this->administrators->isLast($this->userEntity)) {
            $form->addError($this->translator->translate('admin-user-edit.lastAdministrator'));
            $this->redrawControl('editFormWrapper');
            $this->redrawControl('editForm');
        }
    }

    public function editFormSuccess(Form $form) : void
    {
        $values = $form->getValues(EditUserValues::class);
        $uuid = $this->getParameter('uuid');

        if (!is_string($uuid)) {
            $this->error('User not found');
        }

        try {
            $remembered = $this->autoLoginService->remembered($this);

            $userEntity = $this->userFacade->update($uuid, $values);

            if ($values->password !== '') {
                // the administrator's own password: this device stays signed in
                $this->autoLoginService->keepSignedIn($this, $userEntity, $remembered);
            }

            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = FlashType::Success;
            $flash->message = $this->translator->translate('admin-user-edit.form.submit.success', ['username' => $values->username]);

            $this->flashMessage($flash);
            $this->redrawControl('flashes');
            $this->redrawControl('editFormWrapper');
            $this->redrawControl('editForm');
            $this['emailsGrid']->reload();
            $this['passwordHistoryGrid']->reload();
            $this['rolesGrid']->reload();
        } catch (Throwable $exception) {
            $this->logger->log($exception, ILogger::EXCEPTION);

            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = FlashType::Danger;
            $flash->message = $this->translator->translate('messages.operationFailed');

            $this->flashMessage($flash);
            $this->redrawControl('flashes');
        }
    }

    protected function createComponentRolesGrid() : Datagrid
    {
        return $this->roleDataGrid
            ->setUserEntity($this->userEntity)
            ->create();
    }

    protected function createComponentEmailsGrid() : Datagrid
    {
        return $this->emailDataGrid
            ->setUserEntity($this->userEntity)
            ->create();
    }

    protected function createComponentPasswordHistoryGrid() : Datagrid
    {
        return $this->passwordHistoryGrid
            ->setUserEntity($this->userEntity)
            ->create();
    }

    protected function createComponentLoginsGrid() : Datagrid
    {
        return $this->loginGrid
            ->setUserEntity($this->userEntity)
            ->create();
    }
}
