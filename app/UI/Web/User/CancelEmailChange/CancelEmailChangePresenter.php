<?php declare(strict_types=1);

namespace App\UI\Web\User\CancelEmailChange;

use App\Forms\IconBootstrapForm;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Model\Enum\FlashType;
use App\Service\UserEmailChangeService;
use Nette\Application\UI\Presenter;
use Nette\Localization\Translator;
use stdClass;

/**
 * The link "it was not me" of the warning about a requested e-mail change. Opening it changes nothing (mail scanners open every
 * link), the request is cancelled by the button.
 *
 * @package App\UI\Web\User\CancelEmailChange
 */
class CancelEmailChangePresenter extends Presenter
{
    public function __construct(
        private readonly UserEmailChangeService $emailChangeService,
        private readonly Translator             $translator,
    )
    {
        parent::__construct();
    }

    public function actionDefault(string $userId, #[\SensitiveParameter] string $key) : void
    {
        // the parameters are required, the form reads them
    }

    public function cancelFormSuccess() : void
    {
        $userId = $this->getParameter('userId');
        $key = $this->getParameter('key');
        $cancelled = is_string($userId) && is_string($key) && $this->emailChangeService->cancel($userId, $key);

        $flash = new stdClass();
        $flash->place = 'general';
        $flash->type = $cancelled ? FlashType::Success : FlashType::Danger;
        $flash->message = $this->translator->translate($cancelled ? 'web-user-cancelEmailChange.success' : 'web-user-cancelEmailChange.invalid');

        $this->flashMessage($flash);
        $this->redirect(':Web:User:Login:default');
    }

    protected function createComponentCancelForm() : IconBootstrapForm
    {
        $form = new IconBootstrapForm();
        $form->setTranslator($this->translator);

        $form->addSubmit('cancel', 'web-user-cancelEmailChange.form.submit')
            ->setHtmlAttribute('class', 'btn-danger')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-ban');

        $form->onSuccess[] = $this->cancelFormSuccess(...);

        return $form;
    }
}
