<?php declare(strict_types=1);

namespace App\UI\Admin\User\Edit;

use App\Core\AutoLoginService;
use App\Forms\IconBootstrapForm;
use App\Forms\PasswordFormControlFactory;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Model\Entity\UserEntity;
use App\Model\Enum\FlashType;
use App\Model\Facade\AdminUserPasswordFacade;
use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Localization\Translator;
use Nette\Utils\Arrays;
use stdClass;
use Throwable;
use Tracy\ILogger;

/**
 * The administrator sets a new password: it goes into the history, the "stay logged in" records and waiting links end and the owner
 * is told.
 *
 * @package App\UI\Admin\User\Edit
 */
class UserPasswordControl extends Control
{
    /** @var array<callable(): void> called after a successful save */
    public array $onSaved;

    public function __construct(
        private readonly UserEntity                 $userEntity,
        private readonly Translator                 $translator,
        private readonly ILogger                    $logger,
        private readonly PasswordFormControlFactory $passwords,
        private readonly AdminUserPasswordFacade                 $passwordFacade,
        private readonly AutoLoginService           $autoLoginService,
        private readonly OwnPasswordConfirmation $confirmation,
    )
    {
        $this->onSaved = [];
    }

    public function render() : void
    {
        $this->getTemplate()->setFile(__DIR__ . '/userPassword.latte');
        $this->getTemplate()->render();
    }

    public function formSuccess(Form $form) : void
    {
        if (!$this->confirmation->confirms($form, $this->userEntity)) {
            $this->redrawControl('form');

            return;
        }

        $values = $form->getValues(UserPasswordValues::class);

        try {
            // ask BEFORE the change: it deletes the tokens
            $remembered = $this->autoLoginService->remembered($this->getPresenter());

            $userEntity = $this->passwordFacade->changePassword($this->userEntity->uuid->toString(), $values->password);

            // the administrator's own password: this device stays signed in
            $this->autoLoginService->keepSignedIn($this->getPresenter(), $userEntity, $remembered);
        } catch (Throwable $exception) {
            $this->logger->log($exception, ILogger::EXCEPTION);

            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = FlashType::Danger;
            $flash->message = $this->translator->translate('messages.operationFailed');

            $this->getPresenter()->flashMessage($flash);
            $this->getPresenter()->redrawControl('flashes');

            return;
        }

        $flash = new stdClass();
        $flash->place = 'general';
        $flash->type = FlashType::Success;
        $flash->message = $this->translator->translate('admin-user-edit.passwordForm.success');

        $this->getPresenter()->flashMessage($flash);
        $this->getPresenter()->redrawControl('flashes');

        $this->redrawControl('form');
        Arrays::invoke($this->onSaved);
    }

    protected function createComponentForm() : IconBootstrapForm
    {
        $form = new IconBootstrapForm();

        $form->setTranslator($this->translator);
        $form->setAjax(true);

        $password = $this->passwords->create('admin-user-edit.form.password.label');
        $password->setHistoryUser($this->userEntity);

        $form->addComponent($password, 'password');

        $form->addPassword('password2', 'admin-user-edit.form.password2.label')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->setOmitted()
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-lock')
            ->setRequired('admin-user-edit.form.password2.required')
            ->addRule(Form::Equal, 'admin-user-edit.form.password2.ruleEqual', $password);

        $this->confirmation->addTo($form, $this->userEntity);

        $form->addSubmit('send', 'admin-user-edit.passwordForm.submit')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-key');

        $form->onError[] = function () : void {
            $this->redrawControl('form');
        };
        $form->onSuccess[] = $this->formSuccess(...);

        return $form;
    }
}
