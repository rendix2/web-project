<?php declare(strict_types=1);

namespace App\UI\Web\User\Activation;

use App\Forms\IconBootstrapForm;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Model\Enum\ActivationResult;
use App\Model\Enum\FlashType;
use App\Model\Facade\ActivationFacade;
use Nette\Application\UI\Presenter;
use Nette\Forms\Form;
use Nette\Localization\Translator;
use stdClass;

/**
 * The link of the registration mail. Opening it changes nothing (a mail scanner opens every link, and a GET must not change a
 * state): the account is activated by the button, a POST of the form.
 *
 * @package App\UI\Web\User\Activation
 */
class ActivationPresenter extends Presenter
{
    public function __construct(
        private readonly ActivationFacade $activations,
        private readonly Translator       $translator,
    )
    {
        parent::__construct();
    }

    public function actionDefault(string $userId, #[\SensitiveParameter] string $key) : void
    {
        // the parameters are required, the form reads them
    }

    public function activateFormSuccess(IconBootstrapForm $form) : void
    {
        $userId = $this->getParameter('userId');
        $key = $this->getParameter('key');
        $result = ActivationResult::InvalidLink;

        if (is_string($userId) && is_string($key)) {
            $result = $this->activations->activate($userId, $key, $form->getValues(ActivationValues::class)->password);
        }

        if ($result === ActivationResult::WrongPassword || $result === ActivationResult::Blocked) {
            $form->addError($result === ActivationResult::Blocked ? 'web-user-activation.form.password.blocked' : 'web-user-activation.form.password.notMatch');

            return;
        }

        $activated = $result === ActivationResult::Activated;

        $flash = new stdClass();
        $flash->place = 'general';
        $flash->type = $activated ? FlashType::Success : FlashType::Danger;
        $flash->message = $this->translator->translate($activated ? 'web-user-activation.success' : 'web-user-activation.invalid');

        $this->flashMessage($flash);
        $this->redirect(':Web:User:Login:default');
    }

    protected function createComponentActivateForm() : IconBootstrapForm
    {
        $form = new IconBootstrapForm();
        $form->setTranslator($this->translator);

        $form->addPassword('password', 'web-user-activation.form.password.label')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-lock')
            ->setRequired('web-user-activation.form.password.required');

        $form->addSubmit('activate', 'web-user-activation.form.submit')
            ->setHtmlAttribute('class', 'btn-success')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-user-check');

        $form->onSuccess[] = $this->activateFormSuccess(...);

        return $form;
    }
}
