<?php declare(strict_types=1);

namespace App\UI;

use Contributte\Translation\Translator;
use Nette\Application\Attributes\Persistent;
use Nette\Application\UI\Presenter;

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

    protected function beforeRender() : void
    {
        parent::beforeRender();

        $this->getTemplate()->currentLocale = $this->localeTranslator->getLocale();
    }
}
