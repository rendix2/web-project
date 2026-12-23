<?php declare(strict_types=1);

namespace App\UI\Web\User\Edit;

use App\Core\Attribute\RequiresLogin;
use App\Core\SignedInUser;
use App\Database\EntityManagerDecorator;
use App\Forms\IconBootstrapForm;
use App\Forms\Mapper\UserProfileFormMapper;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Model\Entity\LanguageEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\FlashType;
use App\Model\Facade\UserProfileUpdateFacade;
use Doctrine\DBAL\Exception as DbalException;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\Localization\Translator;
use Nette\Utils\Html;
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
        private readonly EntityManagerDecorator $em,
        private readonly Translator             $translator,
        private readonly ILogger                $logger,
        private readonly UserProfileUpdateFacade $profiles,
        private readonly UserProfileFormMapper $mapper,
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

        $this->mapper->fill($this['editForm'], $userEntity);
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
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-id-card');

        $form->addText('surname', 'admin-user-edit.form.surname.label')
            ->setRequired('admin-user-edit.form.surname.required')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-id-card');

        // the names of the languages are not translation keys: each is written in itself (Html is not translated)
        $languages = [];

        foreach ($this->em->getRepository(LanguageEntity::class)->findPairs() as $id => $name) {
            $languages[$id] = Html::el()->setText($name);
        }

        $form->addSelect('language', 'web-user-edit.form.language.label')
            ->setItems($languages)
            ->setRequired('web-user-edit.form.language.required')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-language');

        $form->addSubmit('send', 'web-user-edit.form.submit.label')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-save');

        $form->onSuccess[] = $this->editFormSuccess(...);

        return $form;
    }
}
