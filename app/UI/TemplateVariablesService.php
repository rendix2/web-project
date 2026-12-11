<?php declare(strict_types=1);

namespace App\UI;

use App\Core\SignedInUser;
use App\Model\Entity\UserEntity;
use Contributte\Translation\Translator;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\ORM\Exception\ORMException;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;
use Nette\Bridges\ApplicationLatte\Template;

/**
 * The variables of every template that the layouts read: the current language (the switcher of the navigation) and the signed in
 * user (the link to the profile). Wired in `config/services.neon` on TemplateFactory::onCreate - composition instead of a base
 * presenter that sets them in beforeRender().
 */
class TemplateVariablesService
{
    public function __construct(
        private readonly Translator             $translator,
        private readonly SignedInUser           $signedInUser,
    )
    {
    }

    public function add(Template $template) : void
    {
        if (!$template instanceof DefaultTemplate) {
            return;
        }

        $template->currentLocale = $this->translator->getLocale();
        // |localDate and the other locale aware filters speak the language of the page, not always Czech
        $template->getLatte()->setLocale($this->translator->getLocale());
        $template->signedInUser = $this->findSignedInUser();
    }

    private function findSignedInUser() : ?UserEntity
    {
        try {
            return $this->signedInUser->find();
        } catch (DbalException | ORMException) {
            // the template of an error page must still render when the database (or the closed entity manager) is the error
            return null;
        }
    }
}
