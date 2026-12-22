<?php declare(strict_types=1);

namespace App\UI\Web\User\ResendActivation;

use App\Forms\IconBootstrapForm;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Model\Enum\FlashType;
use App\Model\Enum\FormAttemptType;
use App\Model\Facade\ActivationFacade;
use App\Service\FormAttemptService;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\Localization\Translator;
use stdClass;
use Throwable;
use Tracy\ILogger;

/**
 * Sends the activation e-mail again. The answer never tells whether the e-mail has an account (the same message for an
 * unknown address, an active account, a blocked sender and a failed send), the number of requests is limited.
 */
class ResendActivationPresenter extends Presenter
{
    public function __construct(
        private readonly Translator         $translator,
        private readonly ActivationFacade         $activationFacade,
        private readonly FormAttemptService $formAttempts,
        private readonly ILogger            $logger,
    )
    {
        parent::__construct();
    }

    public function createComponentResendForm() : IconBootstrapForm
    {
        $form = new IconBootstrapForm();

        $form->setTranslator($this->translator);

        $form->addEmail('email', 'web-user-resendActivation.form.email.label')
            ->setRequired('web-user-resendActivation.form.email.required')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-envelope');

        $form->addSubmit('send', 'web-user-resendActivation.form.submit.label')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-paper-plane');

        $form->onSuccess[] = $this->resendFormSuccess(...);

        return $form;
    }

    public function resendFormSuccess(Form $form) : void
    {
        $values = $form->getValues(ResendActivationValues::class);
        $ip = $this->getHttpRequest()->getRemoteAddress() ?? '0.0.0.0';
        $type = FormAttemptType::ActivationResend;

        if (!$this->formAttempts->isIpBlocked($type, $ip) && !$this->formAttempts->isEmailBlocked($type, $values->email)) {
            $this->formAttempts->log($type, $values->email, $ip);

            try {
                $this->activationFacade->resendActivation($values->email);
            } catch (Throwable $exception) {
                // only logged: an error message only for existing accounts would reveal them
                $this->logger->log($exception, ILogger::EXCEPTION);
            }
        }

        $flash = new stdClass();
        $flash->place = 'general';
        $flash->type = FlashType::Info;
        $flash->message = $this->translator->translate('web-user-resendActivation.form.submit.success');

        $this->flashMessage($flash);
        $this->redrawControl('flashes');
    }
}
