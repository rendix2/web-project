<?php declare(strict_types=1);

namespace App\UI\Web\User\Logout;

use App\Core\AutoLoginService;
use App\Forms\IconBootstrapForm;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Model\Enum\FlashType;
use Nette\Application\UI\Presenter;
use Nette\Localization\Translator;
use stdClass;

/**
 * Signing out is a POST (a GET must not change a state: a link on another site, an image or a prefetch would sign the visitor out).
 * The navigation holds a small form that posts the signal of `logoutForm`; the address itself shows a page with the same button.
 *
 * @package App\UI\Web\User\Logout
 */
class LogoutPresenter extends Presenter
{
    public function __construct(
        private readonly Translator       $translator,
        private readonly AutoLoginService $autoLoginService,
    )
    {
        parent::__construct();
    }

    public function actionDefault() : void
    {
        // Odhlášení už odhlášeného není chyba (typicky dvojklik na tlačítko, otevřená druhá záložka,
        // vrácení se v historii prohlížeče zpět) - stačí ho poslat na login, ne mu ukázat error page.
        if (!$this->getUser()->isLoggedIn()) {
            $this->redirect(':Web:User:Login:default');
        }
    }

    public function logoutFormSuccess() : void
    {
        // token "zůstat přihlášen" pryč z databáze i cookie z prohlížeče
        $this->autoLoginService->forget($this);

        $this->getUser()->logout(true);

        $flash = new stdClass();
        $flash->place = 'general';
        $flash->type = FlashType::Success;
        $flash->message = $this->translator->translate('web-user-logout.success');

        $this->flashMessage($flash);
        $this->redirect(':Web:User:Login:default');
    }

    protected function createComponentLogoutForm() : IconBootstrapForm
    {
        $form = new IconBootstrapForm();
        $form->setTranslator($this->translator);

        $form->addSubmit('logout', 'web-user-logout.form.submit')
            ->setHtmlAttribute('class', 'btn-secondary')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-sign-out-alt');

        $form->onSuccess[] = $this->logoutFormSuccess(...);

        return $form;
    }
}
