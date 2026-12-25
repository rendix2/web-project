<?php declare(strict_types=1);

namespace App\UI\Web\User\Registration;

use App\Forms\EmailFormControl;
use App\Forms\EmailFormControlFactory;
use App\Forms\IconBootstrapForm;
use App\Forms\PasswordFormControlFactory;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Forms\UsernameFormControlFactory;
use App\Model\Enum\FlashType;
use App\Model\Enum\FormAttemptType;
use App\Model\Facade\RegistrationFacade;
use App\Service\FormAttemptService;
use Contributte\Translation\Translator;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\Http\IRequest;
use stdClass;
use Throwable;
use Tracy\ILogger;

class RegistrationPresenter extends Presenter
{
    public function __construct(
        private readonly Translator                 $translator,
        private readonly PasswordFormControlFactory $passwordFormControlFactory,
        private readonly EmailFormControlFactory    $emailFormControlFactory,
        private readonly UsernameFormControlFactory $usernameFormControlFactory,
        private readonly RegistrationFacade                 $registrationFacade,
        private readonly FormAttemptService         $formAttempts,
        private readonly ILogger                    $logger,
    )
    {
        parent::__construct();
    }

    public function createComponentRegistrationForm() : IconBootstrapForm
    {
        $form = new IconBootstrapForm();

        $form->setTranslator($this->translator);

        $form->addText('name', 'admin-user-edit.form.name.label')
            ->setRequired('admin-user-edit.form.name.required')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-id-card');

        $form->addText('surname', 'admin-user-edit.form.surname.label')
            ->setRequired('admin-user-edit.form.surname.required')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-id-card');

        $usernameControl = $this->usernameFormControlFactory->create('admin-user-edit.form.username.label');
        $emailControl = $this->emailFormControlFactory->create('admin-user-edit.form.email.label');

        // "it exists" is an answer about an account: an address that asked too often is not given it (onSuccess says why)
        // (asked only of a submission: the page itself answers nothing)
        $isSubmission = $this->getHttpRequest()->isMethod(IRequest::Post);

        if ($isSubmission && $this->formAttempts->isIpBlocked(FormAttemptType::Registration, $this->clientIp())) {
            $usernameControl->withoutExistenceCheck();
            $emailControl->withoutExistenceCheck();
        }

        $form->addComponent($usernameControl, 'username');
        $form->addComponent($emailControl, 'email');

        $passwordControl = $this->passwordFormControlFactory->create('web-user-login.form.password.label');
        $form->addComponent($passwordControl, 'password');

        $form->addPassword('password2', 'admin-user-edit.form.password2.label')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->setOmitted()
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-lock')
            ->setRequired('admin-user-edit.form.password2.required')
            ->addRule(Form::MinLength, 'admin-user-edit.form.password2.ruleMinLength', 8)

            ->addConditionOn($passwordControl, Form::Filled, true)
            ->addRule(Form::Equal, 'admin-user-edit.form.password2.ruleEqual', $passwordControl)
            ->endCondition();

        // honeypot: hidden from a person (d-none), a robot that fills every field gives itself away
        $form->addText('homepage', 'web-user-registration.form.homepage.label')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->setOption(IconBootstrapRenderer::HONEYPOT, true)
            ->setHtmlAttribute('tabindex', '-1')
            ->setHtmlAttribute('autocomplete', 'off');

        $form->addSubmit('send', 'web-user-registration.form.submit.label')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-user-plus');

        $form->onSuccess[] = $this->registrationFormSuccess(...);
        // a submission refused for a taken value never gets to onSuccess, it counts here
        $form->onError[] = function () use ($usernameControl, $emailControl) : void {
            if (!$usernameControl->isTaken() && !$emailControl->isTaken()) {
                return;
            }

            $email = $emailControl->getValue();
            $this->formAttempts->log(FormAttemptType::Registration, is_string($email) ? $email : '', $this->clientIp());
        };

        return $form;
    }

    public function registrationFormSuccess(Form $form) : void
    {
        $values = $form->getValues(RegistrationValues::class);

        $ip = $this->clientIp();

        if ($this->formAttempts->isIpBlocked(FormAttemptType::Registration, $ip)) {
            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = FlashType::Danger;
            $flash->message = $this->translator->translate('web-user-registration.form.submit.tooMany');

            $this->flashMessage($flash);
            $this->redrawControl('flashes');

            return;
        }

        try {
            $this->formAttempts->log(FormAttemptType::Registration, $values->email, $ip);

            // a filled honeypot: nothing is created, the robot is told the same as a person
            if ($values->homepage === '') {
                $this->registrationFacade->register($values);
            }

            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = FlashType::Success;
            $flash->message = $this->translator->translate('web-user-registration.form.submit.success', ['username' => $values->username]);

            $this->flashMessage($flash);
            $this->redrawControl('flashes');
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

    protected function beforeRender() : void
    {
        parent::beforeRender();

        $form = $this->getComponent('registrationForm');
        $email = $form->getComponent('email');

        // known after the validation of a submitted form
        $this->getTemplate()->emailTaken = $email instanceof EmailFormControl && $email->isTaken();
    }

    private function clientIp() : string
    {
        return $this->getHttpRequest()->getRemoteAddress() ?? '0.0.0.0';
    }
}
