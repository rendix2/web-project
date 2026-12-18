<?php declare(strict_types=1);

namespace App\UI\Web\User\ChangeEmail;

use App\Core\Attribute\RequiresLogin;
use App\Database\EntityManagerDecorator;
use App\Forms\EmailFormControlFactory;
use App\Forms\IconBootstrapForm;
use App\Forms\PasswordFormControlFactory;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\CurrentPasswordResult;
use App\Model\Enum\FlashType;
use App\Service\CurrentPasswordCheckService;
use App\Service\UserEmailChangeService;
use Nette\Application\AbortException;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\Localization\Translator;
use stdClass;
use Throwable;
use Tracy\Debugger;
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
        private readonly EntityManagerDecorator     $em,
        private readonly Translator                 $translator,
        private readonly CurrentPasswordCheckService $currentPasswords,
        private readonly UserEmailChangeService     $emailChangeService,
        private readonly PasswordFormControlFactory $passwordFormControlFactory,
        private readonly EmailFormControlFactory    $emailFormControlFactory,
        private readonly ILogger                    $logger,
    )
    {
        parent::__construct();
    }

    public function renderDefault() : void
    {
        $history = $this->signedInUser()->emails->toArray();
        // the newest first: the order of the association is the one of the database, which promises none
        usort($history, static fn (UserEmailEntity $a, UserEmailEntity $b) : int => [$b->createdAt, $b->id] <=> [$a->createdAt, $a->id]);

        $this->getTemplate()->emailHistory = $history;
    }

    public function createComponentChangeEmailForm() : IconBootstrapForm
    {
        $form = new IconBootstrapForm();

        $form->setTranslator($this->translator);

        $form->addComponent(
            $this->passwordFormControlFactory->create('web-user-changePassword.form.currentPassword.label'),
            'currentPassword',
        );

        $emailControl = $this->emailFormControlFactory->create('admin-user-edit.form.email.label');
        $emailControl->setExcludeUserId($this->getUser()->getId());

        $form->addComponent($emailControl, 'email');

        $form->addSubmit('send', 'web-user-changeEmail.form.submit.name')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-save');

        $form->onValidate[] = $this->changeEmailFormOnValidate(...);
        $form->onSuccess[] = $this->changeEmailFormSuccess(...);

        return $form;
    }

    public function changeEmailFormOnValidate(Form $form) : void
    {
        $values = $form->getUntrustedValues(ChangeEmailValues::class);

        $userRepository = $this->em->getRepository(UserEntity::class);

        /**
         * @var ?UserEntity $userEntity
         */
        $userEntity = $userRepository
            ->findOneById(
                (string) $this->getUser()
                    ->getId(),
            );

        if ($userEntity === null) {
            $this->error('user not found');
        }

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
                    'id' => $this->getUser()->getId(),
                ]
            );

        if ($userEntity === null) {
            $this->error('user not found');
        }

        if (mb_strtolower($values->email) === mb_strtolower($userEntity->email)) {
            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = FlashType::Info;
            $flash->message = $this->translator->translate('web-user-changeEmail.form.same');

            $this->flashMessage($flash);
            $this->redrawControl('flashes');

            return;
        }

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
            Debugger::log($exception, ILogger::EXCEPTION);

            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = FlashType::Danger;
            $flash->message = $this->translator->translate('web-user-changeEmail.form.submit.error');

            $this->flashMessage($flash);
            $this->redrawControl('flashes');
        }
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
