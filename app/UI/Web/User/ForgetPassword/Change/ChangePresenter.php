<?php declare(strict_types=1);

namespace App\UI\Web\User\ForgetPassword\Change;

use App\Database\EntityManagerDecorator;
use App\Forms\IconBootstrapForm;
use App\Forms\PasswordFormControlFactory;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Model\Entity\UserEntity;
use App\Model\Enum\FlashType;
use App\Model\Enum\PasswordResetLinkState;
use App\Model\Facade\PasswordResetFacade;
use Doctrine\DBAL\Exception as DbalException;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\Http\IResponse;
use Nette\Localization\Translator;
use stdClass;
use Tracy\ILogger;

class ChangePresenter extends Presenter
{
    public function __construct(
        private readonly EntityManagerDecorator     $em,
        private readonly Translator                 $translator,
        private readonly PasswordFormControlFactory $passwordFactory,
        private readonly PasswordResetFacade        $passwordResetFacade,
        private readonly ILogger                    $logger,
    )
    {
        parent::__construct();
    }

    public function actionDefault(string $userId, string $forgetKey) : void
    {
        match ($this->passwordResetFacade->inspect($userId, $forgetKey)) {
            PasswordResetLinkState::Valid => null,
            PasswordResetLinkState::Unknown => $this->error('Tento odkaz pro obnovu hesla je neplatný.', IResponse::S404_NotFound),
            PasswordResetLinkState::Expired => $this->error('Tento odkaz pro obnovu hesla je expirovaný.', IResponse::S403_Forbidden),
        };
    }

    public function createComponentChangePasswordForm() : IconBootstrapForm
    {
        $form = new IconBootstrapForm();

        $form->setTranslator($this->translator);

        $passwordControl = $this->passwordFactory->create((string) $this->translator->translate('web-user-changePassword.form.newPassword.label'));
        $form->addComponent($passwordControl, 'password');

        $form->addPassword('password2', 'admin-user-edit.form.password2.label')
            ->setOmitted()
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-lock')
            ->setRequired('admin-user-edit.form.password2.required')
            ->addRule(Form::MinLength, $this->translator->translate('admin-user-edit.form.password2.ruleMinLength', ['minChars' => 8]), 8)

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

        if ($this->passwordResetFacade->wasUsedBefore($this->userOfTheLink(), $values->password)) {
            $form->addError($this->translator->translate('admin-user-edit.form.password.alreadyUsed'));
            $this->redrawControl('editFormWrapper');
            $this->redrawControl('editForm');
            $this->redrawControl('flashes');
        }
    }

    public function changePasswordFormSuccess(Form $form) : void
    {
        $values = $form->getValues(ChangePasswordValues::class);
        $userEntity = $this->userOfTheLink();

        try {
            $this->passwordResetFacade->reset($userEntity, $values->password);

            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = FlashType::Success;
            $flash->message = $this->translator->translate('web-user-changePassword.form.submit.success');

            $this->flashMessage($flash);
            $this->redirect(':Web:User:Login:default');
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

    private function userOfTheLink() : UserEntity
    {
        $userEntity = $this->em->getRepository(UserEntity::class)->findOneBy(['id' => $this->getParameter('userId')]);

        if ($userEntity === null) {
            $this->error('user not found');
        }

        return $userEntity;
    }
}
