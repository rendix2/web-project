<?php declare(strict_types=1);

namespace App\UI\Admin\User\Edit;

use App\Forms\IconBootstrapForm;
use App\Forms\Mapper\UserFormMapper;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Forms\UsernameFormControlFactory;
use App\Model\Entity\UserEntity;
use App\Model\Enum\FlashType;
use App\Model\Facade\UserFacade;
use App\Service\LastAdministratorService;
use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Localization\Translator;
use Nette\Utils\Arrays;
use stdClass;
use Throwable;
use Tracy\ILogger;

/**
 * The administrator changes the name, the user name and whether the account is active. The e-mail and the password have their own
 * components (UserEmailControl, UserPasswordControl).
 *
 * @package App\UI\Admin\User\Edit
 */
class UserDetailsControl extends Control
{
    /** @var array<callable(): void> called after a successful save */
    public array $onSaved;

    public function __construct(
        private readonly UserEntity                 $userEntity,
        private readonly Translator                 $translator,
        private readonly ILogger                    $logger,
        private readonly UsernameFormControlFactory $usernames,
        private readonly UserFormMapper             $mapper,
        private readonly UserFacade                 $userFacade,
        private readonly LastAdministratorService   $administrators,
    )
    {
        $this->onSaved = [];
    }

    public function render() : void
    {
        $this->getTemplate()->setFile(__DIR__ . '/userDetails.latte');
        $this->getTemplate()->render();
    }

    public function formValidate(Form $form) : void
    {
        $values = $form->getUntrustedValues(EditUserValues::class);

        if (!$values->isActive && $this->administrators->isLast($this->userEntity)) {
            $form->addError($this->translator->translate('admin-user-edit.lastAdministrator'));
        }
    }

    public function formSuccess(Form $form) : void
    {
        $values = $form->getValues(EditUserValues::class);

        try {
            $this->userFacade->update($this->userEntity->uuid->toString(), $values);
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
        $flash->message = $this->translator->translate('admin-user-edit.form.submit.success', ['username' => $values->username]);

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

        $form->addText('name', 'admin-user-edit.form.name.label')
            ->setRequired('admin-user-edit.form.name.required')
            ->setMaxLength(512)
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-id-card');

        $form->addText('surname', 'admin-user-edit.form.surname.label')
            ->setRequired('admin-user-edit.form.surname.required')
            ->setMaxLength(512)
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-id-card');

        $username = $this->usernames->create((string) $this->translator->translate('admin-user-edit.form.username.label'));
        $username->setExcludeUserId($this->userEntity->id);

        $form->addComponent($username, 'username');
        $form->addCheckbox('isActive', 'admin-user-edit.form.isActive.label');

        $form->addSubmit('send', 'admin-user-edit.form.submit.label')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-save');

        $this->mapper->fill($form, $this->userEntity);

        $form->onValidate[] = $this->formValidate(...);

        $form->onError[] = function () : void {
            $this->redrawControl('form');
        };
        $form->onSuccess[] = $this->formSuccess(...);

        return $form;
    }
}
