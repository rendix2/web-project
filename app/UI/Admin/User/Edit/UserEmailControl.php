<?php declare(strict_types=1);

namespace App\UI\Admin\User\Edit;

use App\Forms\EmailFormControlFactory;
use App\Forms\IconBootstrapForm;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Model\Entity\UserEntity;
use App\Model\Enum\FlashType;
use App\Model\Facade\AdminUserEmailFacade;
use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Localization\Translator;
use Nette\Utils\Arrays;
use stdClass;
use Throwable;
use Tracy\ILogger;

/**
 * The administrator changes the e-mail: it goes into the history, waiting links end and the OLD address is told.
 *
 * @package App\UI\Admin\User\Edit
 */
class UserEmailControl extends Control
{
    /** @var array<callable(): void> called after a successful save */
    public array $onSaved;

    public function __construct(
        private readonly UserEntity              $userEntity,
        private readonly Translator              $translator,
        private readonly ILogger                 $logger,
        private readonly EmailFormControlFactory $emails,
        private readonly AdminUserEmailFacade              $emailFacade,
        private readonly OwnPasswordConfirmation $confirmation,
    )
    {
        $this->onSaved = [];
    }

    public function render() : void
    {
        $this->getTemplate()->userEntity = $this->userEntity;
        $this->getTemplate()->setFile(__DIR__ . '/userEmail.latte');
        $this->getTemplate()->render();
    }

    public function formSuccess(Form $form) : void
    {
        if (!$this->confirmation->confirms($form, $this->userEntity)) {
            $this->redrawControl('form');

            return;
        }

        $values = $form->getValues(UserEmailValues::class);

        try {
            $changed = $this->emailFacade->changeEmail($this->userEntity->uuid->toString(), $values->email);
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

        if (!$changed) {
            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = FlashType::Info;
            $flash->message = $this->translator->translate('admin-user-edit.emailForm.same');

            $this->getPresenter()->flashMessage($flash);
            $this->getPresenter()->redrawControl('flashes');

            return;
        }

        $flash = new stdClass();
        $flash->place = 'general';
        $flash->type = FlashType::Success;
        $flash->message = $this->translator->translate('admin-user-edit.emailForm.success');

        $this->getPresenter()->flashMessage($flash);
        $this->getPresenter()->redrawControl('flashes');

        $form->reset();
        $this->redrawControl('form');
        Arrays::invoke($this->onSaved);
    }

    protected function createComponentForm() : IconBootstrapForm
    {
        $form = new IconBootstrapForm();

        $form->setTranslator($this->translator);
        $form->setAjax(true);

        $email = $this->emails->create('admin-user-edit.emailForm.new');
        $email->setExcludeUserId($this->userEntity->id);

        $form->addComponent($email, 'email');

        $this->confirmation->addTo($form, $this->userEntity);

        $form->addSubmit('send', 'admin-user-edit.emailForm.submit')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-save');

        $form->onError[] = function () : void {
            $this->redrawControl('form');
        };
        $form->onSuccess[] = $this->formSuccess(...);

        return $form;
    }
}
