<?php declare(strict_types=1);

namespace App\UI;

use App\Core\AutoLoginService;
use Contributte\Translation\Translator;
use Nette\Application\Attributes\Persistent;
use Nette\Application\UI\Presenter;
use stdClass;

/**
 * The language of the visitor: `?locale=en` is carried by every link and redirect of a presenter that extends this class
 * (contributte/translation reads it from the router, an unknown value falls back to the default language).
 */
abstract class LocalizedPresenter extends Presenter
{
    /** a default at the declaration on purpose: Nette leaves a persistent parameter with its default value out of the links */
    #[Persistent]
    public ?string $locale = null;

    private Translator $localeTranslator;

    public function injectLocaleTranslator(Translator $translator) : void
    {
        $this->localeTranslator = $translator;
    }

    public function startup() : void
    {
        parent::startup();

        $notice = $this->getSession(AutoLoginService::NOTICE_SECTION);

        if ($notice->get(AutoLoginService::PASSWORD_CHANGED) !== true) {
            return;
        }

        $notice->remove(AutoLoginService::PASSWORD_CHANGED);

        // told on the login page: the page that was asked for may not exist for a visitor (an error page would hide the reason)
        $flash = new stdClass();
        $flash->place = 'general';
        $flash->type = 'warning';
        $flash->message = $this->localeTranslator->translate('web-menu.signedOutPasswordChanged');

        $this->flashMessage($flash);
        $this->redirect(':Web:User:Login:default');
    }

    protected function beforeRender() : void
    {
        parent::beforeRender();

        $this->getTemplate()->currentLocale = $this->localeTranslator->getLocale();
    }
}
