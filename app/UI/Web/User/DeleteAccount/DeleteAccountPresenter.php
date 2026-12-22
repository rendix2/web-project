<?php declare(strict_types=1);

namespace App\UI\Web\User\DeleteAccount;

use App\Core\Attribute\RequiresLogin;
use App\Core\AutoLoginService;
use App\Core\SignedInUser;
use App\Forms\IconBootstrapForm;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Model\Enum\AccountDeletionResult;
use App\Model\Enum\CurrentPasswordResult;
use App\Model\Enum\FlashType;
use App\Model\Facade\AccountDeletionFacade;
use App\Service\CurrentPasswordCheckService;
use Doctrine\DBAL\Exception as DbalException;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\Localization\Translator;
use stdClass;
use Tracy\ILogger;

/**
 * class DeleteAccountPresenter
 *
 * @package App\UI\Web\User\DeleteAccount
 */
#[RequiresLogin]
class DeleteAccountPresenter extends Presenter
{
    public function __construct(
        private readonly SignedInUser $signedInUser,
        private readonly Translator             $translator,
        private readonly AccountDeletionFacade  $accountDeletionFacade,
        private readonly CurrentPasswordCheckService $currentPasswords,
        private readonly AutoLoginService       $autoLoginService,
        private readonly ILogger                $logger,
    )
    {
        parent::__construct();
    }

    public function createComponentDeleteForm() : IconBootstrapForm
    {
        $form = new IconBootstrapForm();
        $form->setTranslator($this->translator);

        $form->addPassword('currentPassword', 'web-user-deleteAccount.form.currentPassword.label')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->setRequired('web-user-deleteAccount.form.currentPassword.required')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-lock');

        $form->addCheckbox('confirm', 'web-user-deleteAccount.form.confirm.label')
            ->setRequired('web-user-deleteAccount.form.confirm.required');

        $form->addSubmit('delete', 'web-user-deleteAccount.form.submit')
            ->setHtmlAttribute('class', 'btn-danger mt-2')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-trash');

        $form->onValidate[] = $this->deleteFormValidate(...);
        $form->onSuccess[] = $this->deleteFormSuccess(...);

        return $form;
    }

    public function deleteFormValidate(Form $form) : void
    {
        $values = $form->getUntrustedValues(DeleteAccountValues::class);
        $userEntity = $this->signedInUser->get();

        $current = $this->currentPasswords->check($userEntity, $values->currentPassword);

        if ($current === CurrentPasswordResult::Blocked) {
            $form->addError('web-user-changePassword.form.currentPassword.blocked');
        } elseif ($current === CurrentPasswordResult::Wrong) {
            $form->addError('web-user-deleteAccount.form.currentPassword.notMatch');
        }
    }

    public function deleteFormSuccess(Form $form) : void
    {
        $userEntity = $this->signedInUser->get();

        try {
            $result = $this->accountDeletionFacade->delete($userEntity);
        } catch (DbalException $exception) {
            $this->logger->log($exception, ILogger::EXCEPTION);
            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = FlashType::Danger;
            $flash->message = $this->translator->translate('messages.operationFailed');

            $this->flashMessage($flash);
            $this->redirect('this');
        }

        if ($result === AccountDeletionResult::LastAdministrator) {
            $form->addError('web-user-deleteAccount.lastAdministrator');

            return;
        }

        // the cookie of this device: the records of all of them went with the account
        $this->autoLoginService->forget($this);
        $this->getUser()->logout(true);

        $flash = new stdClass();
        $flash->place = 'general';
        $flash->type = FlashType::Success;
        $flash->message = $this->translator->translate('web-user-deleteAccount.deleted');

        $this->flashMessage($flash);
        $this->redirect(':Web:User:Login:default');
    }
}
