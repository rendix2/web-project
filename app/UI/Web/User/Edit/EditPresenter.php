<?php declare(strict_types=1);

namespace App\UI\Web\User\Edit;

use App\Core\Attribute\RequiresLogin;
use App\Core\SignedInUser;
use App\Database\EntityManagerDecorator;
use App\Forms\IconBootstrapForm;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Model\Entity\UserEntity;
use App\Model\Enum\FlashType;
use App\Model\Facade\UserProfileUpdateFacade;
use Doctrine\DBAL\Exception as DbalException;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\Localization\Translator;
use Psr\Clock\ClockInterface;
use stdClass;
use Tracy\ILogger;

/**
 * class EditPresenter
 *
 * @package App\UI\Web\User\Edit
 */
#[RequiresLogin]
class EditPresenter extends Presenter
{
    public function __construct(
        private readonly SignedInUser $signedInUser,
        private readonly ClockInterface         $clock,
        private readonly EntityManagerDecorator $em,
        private readonly Translator             $translator,
        private readonly ILogger                $logger,
        private readonly UserProfileUpdateFacade $profiles,
    )
    {
        parent::__construct();
    }

    public function actionDefault() : void
    {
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

        $this['editForm']->setDefaults(
            [
                'name' => $userEntity->name,
                'surname' => $userEntity->surname,
            ]
        );
    }

    public function editFormSuccess(Form $form) : void
    {
        $values = $form->getValues(EditUserProfileValues::class);

        $userId = $this->signedInUser->id();

        if ($userId === null) {
            $this->error('user not found');
        }

        try {
            $this->profiles->update($userId, $values);

            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = FlashType::Success;
            $flash->message = $this->translator->translate('web-user-edit.form.submit.success');

            $this->flashMessage($flash);
            $this->redrawControl('flashes');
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

    protected function createComponentEditForm() : IconBootstrapForm
    {
        $form = new IconBootstrapForm();

        $form->setTranslator($this->translator);

        $form->addText('name', 'admin-user-edit.form.name.label')
            ->setRequired('admin-user-edit.form.name.required')
            ->setMaxLength(512)
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-id-card');

        $form->addText('surname', 'admin-user-edit.form.surname.label')
            ->setRequired('admin-user-edit.form.surname.required')
            ->setMaxLength(512)
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-id-card');

        $form->addSubmit('send', 'web-user-edit.form.submit.label')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-save');

        $form->onSuccess[] = $this->editFormSuccess(...);

        return $form;
    }
}
