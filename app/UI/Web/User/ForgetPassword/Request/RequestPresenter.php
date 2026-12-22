<?php declare(strict_types=1);

namespace App\UI\Web\User\ForgetPassword\Request;

use App\Forms\IconBootstrapForm;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Model\Enum\FlashType;
use App\Model\Enum\PasswordResetRequestResult;
use App\Model\Facade\PasswordResetRequestFacade;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\Localization\Translator;
use stdClass;

class RequestPresenter extends Presenter
{
    public function __construct(
        private readonly Translator                 $translator,
        private readonly PasswordResetRequestFacade $resetRequests,
    )
    {
        parent::__construct();
    }

    public function createComponentRequestForm() : IconBootstrapForm
    {
        $form = new IconBootstrapForm();

        $form->setTranslator($this->translator);

        $form->addEmail('email', 'admin-user-edit.form.email.label')
            ->setRequired('admin-user-edit.form.email.required')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-at');

        $form->addSubmit('request', 'web-user-forgetPassword-request.form.submit.label')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-paper-plane');

        $form->onSuccess[] = $this->requestFormSuccess(...);

        return $form;
    }

    /**
     * Odpověď (i časování, nakolik to jde) je ZÁMĚRNĚ stejná bez ohledu na to, jestli daný e-mail
     * v databázi existuje - jinak by šlo formulář zneužít k enumeraci registrovaných e-mailů
     * (zkoušet adresy a podle chybové/úspěšné odpovědi poznat, kdo má účet). Nikdy sem proto
     * nepřidávej `$this->error(...)`/jinou odlišitelnou odpověď pro "e-mail nenalezen".
     */
    public function requestFormSuccess(Form $form) : void
    {
        $values = $form->getValues(CreatePasswordRequestValues::class);
        $ip = $this->getHttpRequest()->getRemoteAddress() ?? '0.0.0.0';

        $result = $this->resetRequests->request($values->email, $ip);

        // The same message whether the address was found, unknown or the requester blocked (see above) - unless an operational error
        // stopped the link: that one says so, a "success" next to it would only confuse.
        $flash = new stdClass();
        $flash->place = 'general';

        if ($result === PasswordResetRequestResult::Failed) {
            $flash->type = FlashType::Danger;
            $flash->message = $this->translator->translate('web-user-forgetPassword-request.form.submit.error');
        } else {
            $flash->type = FlashType::Info;
            $flash->message = $this->translator->translate('web-user-forgetPassword-request.form.submit.success');
        }

        $this->flashMessage($flash);
        $this->redrawControl('flashes');
    }
}
