<?php declare(strict_types=1);

namespace App\UI\Web\User\ChangeEmail;

use App\Core\Attribute\RequiresLogin;
use App\Core\SignedInUser;
use App\Database\EntityManagerDecorator;
use App\Forms\EmailFormControlFactory;
use App\Forms\IconBootstrapForm;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\CurrentPasswordResult;
use App\Model\Enum\FlashType;
use App\Model\Enum\FormAttemptType;
use App\Model\Rule\EmailChangeRule;
use App\Service\CurrentPasswordCheckService;
use App\Service\FormAttemptService;
use App\Service\UserEmailChangeService;
use Nette\Application\AbortException;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\Http\IRequest;
use Nette\Localization\Translator;
use stdClass;
use Throwable;
use Tracy\ILogger;

/**
 * class ChangeEmailPresenter
 *
 * @package App\UI\Web\User\ChangeEmail
 */
#[RequiresLogin]
class ChangeEmailPresenter extends Presenter
{
    public function __construct(
        private readonly SignedInUser $signedInUser,
        private readonly EntityManagerDecorator     $em,
        private readonly Translator                 $translator,
        private readonly CurrentPasswordCheckService $currentPasswords,
        private readonly UserEmailChangeService     $emailChangeService,
        private readonly EmailFormControlFactory    $emailFormControlFactory,
        private readonly EmailChangeRule            $emailRule,
        private readonly FormAttemptService         $formAttempts,
        private readonly ILogger                    $logger,
    )
    {
        parent::__construct();
    }

    public function renderDefault() : void
    {
        $history = $this->signedInUser->get()->emails->toArray();
        // the newest first: the order of the association is the one of the database, which promises none
        usort($history, static fn (UserEmailEntity $a, UserEmailEntity $b) : int => [$b->createdAt, $b->id] <=> [$a->createdAt, $a->id]);

        $this->getTemplate()->emailHistory = $history;
    }

    public function createComponentChangeEmailForm() : IconBootstrapForm
    {
        $form = new IconBootstrapForm();

        $form->setTranslator($this->translator);

        // the current password is only compared with the account: the rules of a NEW password would lock out a weaker one
        $form->addPassword('currentPassword', 'web-user-changePassword.form.currentPassword.label')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->setRequired('admin-user-edit.form.password.required')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-lock');

        $emailControl = $this->emailFormControlFactory->create('admin-user-edit.form.email.label');
        $emailControl->setExcludeUserId($this->signedInUser->id());

        // "it exists" is an answer about an account: a visitor who asked too often is not given it (onSuccess says why)
        // (asked only of a submission: the page itself answers nothing)
        $isSubmission = $this->getHttpRequest()->isMethod(IRequest::Post);

        if ($isSubmission && $this->isLimited($this->signedInUser->get())) {
            $emailControl->withoutExistenceCheck();
        }

        $form->addComponent($emailControl, 'email');

        $form->addSubmit('send', 'web-user-changeEmail.form.submit.name')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-save');

        $form->onValidate[] = $this->changeEmailFormOnValidate(...);
        $form->onSuccess[] = $this->changeEmailFormSuccess(...);
        // a submission refused for a taken address never gets to onSuccess, it counts here
        $form->onError[] = function () use ($emailControl) : void {
            if ($emailControl->isTaken()) {
                $this->formAttempts->log(FormAttemptType::EmailChange, $this->signedInUser->get()->email, $this->clientIp());
            }
        };

        return $form;
    }

    public function changeEmailFormOnValidate(Form $form) : void
    {
        $values = $form->getUntrustedValues(ChangeEmailValues::class);

        $userEntity = $this->signedInUser->get();

        $current = $this->currentPasswords->check($userEntity, $values->currentPassword);

        if ($current !== CurrentPasswordResult::Correct) {
            $form->addError(
                $current === CurrentPasswordResult::Blocked
                    ? 'web-user-changePassword.form.currentPassword.blocked'
                    : 'web-user-changePassword.form.currentPassword.notMatch'
            );
        }
    }

    public function changeEmailFormSuccess(Form $form) : void
    {
        $values = $form->getValues(ChangeEmailValues::class);

        $userEntity = $this->em
            ->getRepository(UserEntity::class)
            ->findOneBy(
                [
                    'id' => $this->signedInUser->id(),
                ]
            );

        if ($userEntity === null) {
            $this->error('user not found');
        }

        if ($this->emailRule->isSameAddress($values->email, $userEntity->email)) {
            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = FlashType::Info;
            $flash->message = $this->translator->translate('web-user-changeEmail.form.same');

            $this->flashMessage($flash);
            $this->redrawControl('flashes');

            return;
        }

        // every request sends a mail to an address the visitor typed: limited per account and per IP address
        if ($this->isLimited($userEntity)) {
            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = FlashType::Danger;
            $flash->message = $this->translator->translate('web-user-changeEmail.form.submit.blocked');

            $this->flashMessage($flash);
            $this->redrawControl('flashes');

            return;
        }

        $this->formAttempts->log(FormAttemptType::EmailChange, $userEntity->email, $this->clientIp());

        try {
            // nothing is changed here: the new address gets a confirmation link, the current one a warning
            $this->emailChangeService->request($userEntity, $values->email);

            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = FlashType::Success;
            $flash->message = $this->translator->translate('web-user-changeEmail.form.submit.success');

            $this->flashMessage($flash);
            $this->redrawControl('flashes');
            $this->redirect('this');
        } catch (AbortException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->logger->log($exception, ILogger::EXCEPTION);

            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = FlashType::Danger;
            $flash->message = $this->translator->translate('web-user-changeEmail.form.submit.error');

            $this->flashMessage($flash);
            $this->redrawControl('flashes');
        }
    }

    private function isLimited(UserEntity $user) : bool
    {
        $type = FormAttemptType::EmailChange;
        $ipBlocked = $this->formAttempts->isIpBlocked($type, $this->clientIp());
        $accountBlocked = $this->formAttempts->isEmailBlocked($type, $user->email);

        return $ipBlocked || $accountBlocked;
    }

    private function clientIp() : string
    {
        return $this->getHttpRequest()->getRemoteAddress() ?? '0.0.0.0';
    }
}
