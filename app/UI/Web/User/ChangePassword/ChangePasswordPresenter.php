<?php declare(strict_types=1);

namespace App\UI\Web\User\ChangePassword;

use App\Core\Attribute\RequiresLogin;
use App\Core\AutoLoginService;
use App\Core\SignedInUser;
use App\Forms\IconBootstrapForm;
use App\Forms\PasswordFormControlFactory;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Model\Entity\UserPasswordEntity;
use App\Model\Enum\CurrentPasswordResult;
use App\Model\Enum\FlashType;
use App\Model\Facade\PasswordChangeFacade;
use App\Service\CurrentPasswordCheckService;
use Doctrine\DBAL\Exception as DbalException;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\Localization\Translator;
use stdClass;
use Tracy\ILogger;

#[RequiresLogin]
class ChangePasswordPresenter extends Presenter
{
    public function __construct(
        private readonly SignedInUser $signedInUser,
        private readonly Translator                 $translator,
        private readonly PasswordChangeFacade       $passwordChangeFacade,
        private readonly PasswordFormControlFactory $passwordFormControlFactory,
        private readonly ILogger                    $logger,
        private readonly AutoLoginService           $autoLoginService,
        private readonly CurrentPasswordCheckService $currentPasswords,
    )
    {
        parent::__construct();
    }

    public function renderDefault() : void
    {
        $history = $this->signedInUser->get()->passwords->toArray();
        // the newest first: the order of the association is the one of the database, which promises none
        usort($history, static fn (UserPasswordEntity $a, UserPasswordEntity $b) : int => [$b->createdAt, $b->id] <=> [$a->createdAt, $a->id]);

        $this->getTemplate()->passwordHistory = $history;
    }

    public function createComponentChangePasswordForm() : IconBootstrapForm
    {
        $form = new IconBootstrapForm();

        $form->setTranslator($this->translator);

        // the current password is only compared with the account: the rules of a NEW password would lock out a weaker one
        $form->addPassword('currentPassword', 'web-user-changePassword.form.currentPassword.label')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->setRequired('admin-user-edit.form.password.required')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-lock');

        $passwordControl = $this->passwordFormControlFactory->create('web-user-changePassword.form.newPassword.label');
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

        $form->addSubmit('send', 'web-user-changePassword.form.submit.name')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-key');

        $form->onValidate[] = $this->changePasswordFormOnValidate(...);
        $form->onSuccess[] = $this->changePasswordFormSuccess(...);

        return $form;
    }

    public function changePasswordFormOnValidate(Form $form) : void
    {
        $values = $form->getUntrustedValues(ChangePasswordValues::class);
        $userEntity = $this->signedInUser->get();

        $current = $this->currentPasswords->check($userEntity, $values->currentPassword);

        if ($current !== CurrentPasswordResult::Correct) {
            $form->addError(
                $current === CurrentPasswordResult::Blocked
                    ? 'web-user-changePassword.form.currentPassword.blocked'
                    : 'web-user-changePassword.form.currentPassword.notMatch'
            );

            return;
        }

        if ($this->passwordChangeFacade->wasUsedBefore($userEntity, $values->password)) {
            $form->addError('admin-user-edit.form.password.alreadyUsed');
            $this->redrawControl('changePasswordFormWrapper');
            $this->redrawControl('changePasswordForm');
            $this->redrawControl('flashes');
        }
    }

    public function changePasswordFormSuccess(Form $form) : void
    {
        $values = $form->getValues(ChangePasswordValues::class);
        $userEntity = $this->signedInUser->get();

        // ask BEFORE the change: it deletes the tokens
        $remembered = $this->autoLoginService->remembered($this);

        try {
            $this->passwordChangeFacade->change($userEntity, $values->password);

            $this->autoLoginService->keepSignedIn($this, $userEntity, $remembered);

            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = FlashType::Success;
            $flash->message = $this->translator->translate('web-user-changePassword.form.submit.success');

            $this->flashMessage($flash);
            $this->redrawControl('flashes');
            $this->redrawControl('changePasswordFormWrapper');
            $this->redrawControl('changePasswordForm');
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
