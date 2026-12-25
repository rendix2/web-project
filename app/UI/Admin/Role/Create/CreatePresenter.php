<?php declare(strict_types=1);

namespace App\UI\Admin\Role\Create;

use App\Core\Attribute\RequiresPermission;
use App\Forms\IconBootstrapForm;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Model\Enum\AccessResource;
use App\Model\Enum\FlashType;
use App\Model\Facade\AdminRoleCreateFacade;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\Localization\Translator;
use stdClass;
use Tracy\ILogger;

/**
 * class CreatePresenter
 *
 * @package App\UI\Admin\Role\Create
 */
#[RequiresPermission(AccessResource::Roles)]
class CreatePresenter extends Presenter
{
    public function __construct(
        private readonly Translator                 $translator,
        private readonly AdminRoleCreateFacade      $createFacade,
        private readonly ILogger                    $logger,
    )
    {
        parent::__construct();
    }

    public function createComponentCreateForm() : IconBootstrapForm
    {
        $form = new IconBootstrapForm();

        $form->setTranslator($this->translator);
        $form->setAjax(true);

        $form->addText('name', 'admin-role-edit.form.name.label')
            ->setRequired('admin-role-edit.form.name.required')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-user-tag');

        $form->addSubmit('send', 'admin-role-create.form.submit.label')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-plus');

        $form->onSuccess[] = $this->createFormSuccess(...);

        return $form;
    }

    public function createFormSuccess(Form $form) : void
    {
        $values = $form->getValues(CreateRoleValues::class);

        try {
            $this->createFacade->create($values);

            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = FlashType::Success;
            $flash->message = $this->translator->translate('admin-role-create.form.submit.success', ['name' => $values->name]);

            $this->flashMessage($flash);
            $this->redrawControl('flashes');
        } catch (UniqueConstraintViolationException) {
            $form->addError('admin-role-edit.form.name.exists');
            $this->redrawControl();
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
