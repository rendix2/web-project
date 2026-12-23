<?php declare(strict_types=1);

namespace App\UI\Web\User\ForgetPassword\Change;

use App\Forms\IconBootstrapForm;
use App\Forms\PasswordFormControlFactory;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Model\Enum\FlashType;
use App\Model\Enum\LinkState;
use App\Model\Facade\PasswordResetFacade;
use App\Service\PasswordResetLinkException;
use Doctrine\DBAL\Exception as DbalException;
use Nette\Application\Attributes\Requires;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\Http\IResponse;
use Nette\Localization\Translator;
use stdClass;
use Tracy\ILogger;

class ChangePresenter extends Presenter
{
    public function __construct(
        private readonly Translator                 $translator,
        private readonly PasswordFormControlFactory $passwordFactory,
        private readonly PasswordResetFacade        $passwordResetFacade,
        private readonly ILogger                    $logger,
    )
    {
        parent::__construct();
    }

    public function actionDefault(string $userId, #[\SensitiveParameter] string $forgetKey) : void
    {
        try {
            $this->passwordResetFacade->check($userId, $forgetKey);
        } catch (PasswordResetLinkException $exception) {
            $this->refuse($exception);
        }
    }

    #[Requires(actions: 'default')]
    public function createComponentChangePasswordForm() : IconBootstrapForm
    {
        $form = new IconBootstrapForm();

        $form->setTranslator($this->translator);

        $passwordControl = $this->passwordFactory->create('web-user-changePassword.form.newPassword.label');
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

        $form->addSubmit('send', 'web-user-forgetPassword-request.form.submit.label')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-save');

        $form->onValidate[] = $this->changePasswordFormOnValidate(...);
        $form->onSuccess[] = $this->changePasswordFormSuccess(...);

        return $form;
    }

    public function changePasswordFormOnValidate(Form $form) : void
    {
        $values = $form->getUntrustedValues(ChangePasswordValues::class);

        try {
            $usedBefore = $this->passwordResetFacade->wasUsedBefore($this->linkUser(), $this->linkSecret(), $values->password);
        } catch (PasswordResetLinkException $exception) {
            $this->refuse($exception);
        } catch (DbalException $exception) {
            $this->logger->log($exception, ILogger::EXCEPTION);
            $form->addError('web-user-forgetPassword-set.form.submit.error');
            $this->redrawControl('editFormWrapper');
            $this->redrawControl('editForm');
            $this->redrawControl('flashes');

            return;
        }

        if ($usedBefore) {
            $form->addError('admin-user-edit.form.password.alreadyUsed');
            $this->redrawControl('editFormWrapper');
            $this->redrawControl('editForm');
            $this->redrawControl('flashes');
        }
    }

    public function changePasswordFormSuccess(Form $form) : void
    {
        $values = $form->getValues(ChangePasswordValues::class);

        try {
            // the link is checked again HERE: a signal sent to another action of this presenter never runs actionDefault()
            $this->passwordResetFacade->reset($this->linkUser(), $this->linkSecret(), $values->password);

            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = FlashType::Success;
            $flash->message = $this->translator->translate('web-user-changePassword.form.submit.success');

            $this->flashMessage($flash);
            $this->redirect(':Web:User:Login:default');
        } catch (PasswordResetLinkException $exception) {
            $this->refuse($exception);
        } catch (DbalException $exception) {
            $this->logger->log($exception, ILogger::EXCEPTION);
            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = FlashType::Danger;
            $flash->message = $this->translator->translate('web-user-forgetPassword-set.form.submit.error');

            $this->flashMessage($flash);
            $this->redrawControl('flashes');
        }
    }

    private function refuse(PasswordResetLinkException $exception) : never
    {
        if ($exception->state === LinkState::Expired) {
            $this->error('Tento odkaz pro obnovu hesla je expirovaný.', IResponse::S403_Forbidden);
        }

        $this->error('Tento odkaz pro obnovu hesla je neplatný.', IResponse::S404_NotFound);
    }

    private function linkUser() : string
    {
        $userId = $this->getParameter('userId');

        return is_string($userId) ? $userId : '';
    }

    private function linkSecret() : string
    {
        $forgetKey = $this->getParameter('forgetKey');

        return is_string($forgetKey) ? $forgetKey : '';
    }
}
