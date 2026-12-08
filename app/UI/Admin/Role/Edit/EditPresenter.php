<?php declare(strict_types=1);

namespace App\UI\Admin\Role\Edit;

use App\Core\Attribute\RequiresPermission;
use App\Database\EntityManagerDecorator;
use App\Forms\IconBootstrapForm;
use App\Forms\Mapper\RoleFormMapper;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Model\Entity\RoleEntity;
use App\Model\Enum\AccessResource;
use App\Model\Enum\BuiltInRole;
use App\Model\Enum\FlashType;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\Http\IResponse;
use Nette\Localization\Translator;
use stdClass;
use Throwable;
use Tracy\ILogger;

/**
 * class EditPresenter
 *
 * @package App\UI\Admin\Role\Edit
 */
#[RequiresPermission(AccessResource::Roles)]
class EditPresenter extends Presenter
{
    private RoleEntity $roleEntity;

    public function __construct(
        private readonly Translator                 $translator,
        private readonly EntityManagerDecorator     $em,
        private readonly RoleFormMapper             $roleFormMapper,
        private readonly ILogger                    $logger,
    )
    {
        parent::__construct();
    }

    public function actionDefault(string $id) : void
    {
        $roleEntity = $this->em
            ->getRepository(RoleEntity::class)
            ->findOneBy(
                [
                    'id' => $id,
                ]
            );

        if ($roleEntity === null) {
            $this->error('Role not found', IResponse::S404_NotFound);
        }

        $this->roleEntity = $roleEntity;

        $this->roleFormMapper->fill($this['editForm'], $roleEntity);
    }

    public function renderDefault(string $id) : void
    {
        $this->getTemplate()->roleEntity = $this->roleEntity;
    }

    public function createComponentEditForm() : IconBootstrapForm
    {
        $form = new IconBootstrapForm();

        $form->setTranslator($this->translator);
        $form->setAjax(true);

        $form->addText('name', 'admin-role-edit.form.name.label')
            ->setRequired('admin-role-edit.form.name.required')
            ->setMaxLength(512)
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-user-tag');

        $form->addSubmit('send', 'admin-role-edit.form.submit.label')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-save');

        $form->onValidate[] = $this->editFormValidate(...);
        $form->onSuccess[] = $this->editFormSuccess(...);

        return $form;
    }

    public function editFormValidate(Form $form) : void
    {
        $values = $form->getUntrustedValues(EditRoleValues::class);

        // without the role Admin nobody is an administrator: it keeps its name
        if ($this->roleEntity->name === BuiltInRole::Admin->value && $values->name !== BuiltInRole::Admin->value) {
            $form->addError($this->translator->translate('admin-role-edit.adminRole'));
            $this->redrawControl('editFormWrapper');
            $this->redrawControl('editForm');
        }
    }

    public function editFormSuccess(Form $form) : void
    {
        $values = $form->getValues(EditRoleValues::class);

        $roleEntity = $this->em
            ->getRepository(RoleEntity::class)
            ->findOneBy(
                [
                    'id' => $this->getParameter('id'),
                ]
            );

        if ($roleEntity === null) {
            $this->error('Role not found');
        }

        $this->roleFormMapper->apply($values, $roleEntity);

        try {
            $this->em->persist($roleEntity);
            $this->em->flush();

            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = FlashType::Success;
            $flash->message = $this->translator->translate('admin-role-edit.form.submit.success', ['name' => $values->name]);

            $this->flashMessage($flash);
            $this->redrawControl('flashes');
            $this->redrawControl('editFormWrapper');
            $this->redrawControl('editForm');
        } catch (Throwable $exception) {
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
