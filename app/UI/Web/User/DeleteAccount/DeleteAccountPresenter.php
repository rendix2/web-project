<?php declare(strict_types=1);

namespace App\UI\Web\User\DeleteAccount;

use App\Core\Attribute\RequiresLogin;
use App\Core\AutoLoginService;
use App\Database\EntityManagerDecorator;
use App\Forms\IconBootstrapForm;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Model\Entity\UserEntity;
use App\Model\Enum\CurrentPasswordResult;
use App\Model\Enum\FlashType;
use App\Model\Facade\AccountDeletionFacade;
use App\Service\CurrentPasswordCheckService;
use App\Service\LastAdministratorService;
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
        private readonly EntityManagerDecorator $em,
        private readonly Translator             $translator,
        private readonly AccountDeletionFacade  $accountDeletionFacade,
        private readonly CurrentPasswordCheckService $currentPasswords,
        private readonly LastAdministratorService $administrators,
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
        $userEntity = $this->signedInUser();

        $current = $this->currentPasswords->check($userEntity, $values->currentPassword);

        if ($current === CurrentPasswordResult::Blocked) {
            $form->addError($this->translator->translate('web-user-changePassword.form.currentPassword.blocked'));
        } elseif ($current === CurrentPasswordResult::Wrong) {
            $form->addError($this->translator->translate('web-user-deleteAccount.form.currentPassword.notMatch'));
        } elseif ($this->administrators->isLast($userEntity)) {
            $form->addError($this->translator->translate('web-user-deleteAccount.lastAdministrator'));
        }
    }

    public function deleteFormSuccess(Form $form) : void
    {
        $userEntity = $this->signedInUser();

        try {
            // the cookie of this device first, the records of all of them go with the account
            $this->autoLoginService->forget($this);
            $this->accountDeletionFacade->delete($userEntity);
        } catch (DbalException $exception) {
            $this->logger->log($exception, ILogger::EXCEPTION);
            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = FlashType::Danger;
            $flash->message = $this->translator->translate('messages.operationFailed');

            $this->flashMessage($flash);
            $this->redirect('this');
        }

        $this->getUser()->logout(true);

        $flash = new stdClass();
        $flash->place = 'general';
        $flash->type = FlashType::Success;
        $flash->message = $this->translator->translate('web-user-deleteAccount.deleted');

        $this->flashMessage($flash);
        $this->redirect(':Web:User:Login:default');
    }

    private function signedInUser() : UserEntity
    {
        $userEntity = $this->em->getRepository(UserEntity::class)->findOneBy(['id' => $this->getUser()->getId()]);

        if ($userEntity === null) {
            $this->error('user not found');
        }

        return $userEntity;
    }
}
