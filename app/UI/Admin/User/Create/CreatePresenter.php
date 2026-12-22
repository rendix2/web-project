<?php declare(strict_types=1);

namespace App\UI\Admin\User\Create;

use App\Core\Attribute\RequiresPermission;
use App\Forms\EmailFormControlFactory;
use App\Forms\IconBootstrapForm;
use App\Forms\PasswordFormControlFactory;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Forms\UsernameFormControlFactory;
use App\Model\Enum\AccessResource;
use App\Model\Enum\FlashType;
use App\Model\Facade\AdminUserCreateFacade;
use Doctrine\DBAL\Exception as DbalException;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\Localization\Translator;
use stdClass;
use Tracy\ILogger;

#[RequiresPermission(AccessResource::Users)]
class CreatePresenter extends Presenter
{
    public function __construct(
        private readonly Translator                 $translator,
        private readonly AdminUserCreateFacade      $createFacade,
        private readonly PasswordFormControlFactory $passwordFormControlFactory,
        private readonly EmailFormControlFactory    $emailFormControlFactory,
        private readonly UsernameFormControlFactory $usernameFormControlFactory,
        private readonly ILogger                    $logger,
    )
    {
        parent::__construct();
    }

    public function createComponentCreateForm() : IconBootstrapForm
    {
        $form = new IconBootstrapForm();

        $form->setTranslator($this->translator);
        $form->setAjax(true);

        $form->addText('name', 'admin-user-edit.form.name.label')
            ->setRequired('admin-user-edit.form.name.required')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-id-card');

        $form->addText('surname', 'admin-user-edit.form.surname.label')
            ->setRequired('admin-user-edit.form.surname.required')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-id-card');

        $form->addComponent(
            $this->usernameFormControlFactory->create('admin-user-edit.form.username.label'),
            'username'
        );

        $form->addComponent(
            $this->emailFormControlFactory->create('admin-user-edit.form.email.label'),
            'email'
        );

        $passwordControl = $this->passwordFormControlFactory->create('admin-user-edit.form.password.label');
        $form->addComponent($passwordControl, 'password');

        $form->addPassword('password2', 'admin-user-edit.form.password2.label')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->setOmitted()
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-lock')
            ->addConditionOn($passwordControl, Form::Filled, true)
            ->setRequired('admin-user-edit.form.password2.required')
            ->addRule(Form::MinLength, 'admin-user-edit.form.password2.ruleMinLength', 8)
            ->addRule(Form::Equal, 'admin-user-edit.form.password2.ruleEqual', $passwordControl)
            ->endCondition();

        $form->addCheckbox('isActive', 'admin-user-edit.form.isActive.label');

        $form->addSubmit('send', 'admin-user-create.form.submit.label')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-plus');

        $form->onSuccess[] = $this->createFormSuccess(...);

        return $form;
    }

    public function createFormSuccess(Form $form) : void
    {
        $values = $form->getValues(CreateUserValues::class);

        try {
            $this->createFacade->create($values);

            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = FlashType::Success;
            $flash->message = $this->translator->translate('admin-user-create.form.submit.success', ['username' => $values->username]);

            $this->flashMessage($flash);
            $this->redrawControl('flashes');
        } catch (DbalException $exception) {
            $this->logger->log($exception, ILogger::EXCEPTION);
            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = FlashType::Danger;
            $flash->message = $this->translator->translate('messages.operationFailed');

            $this->flashMessage($flash);
            $this->redrawControl('flashes');
        }
    }
}
