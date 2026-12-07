<?php declare(strict_types=1);

namespace App\UI;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserEntity;
use Contributte\Translation\Translator;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\ORM\Exception\ORMException;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;
use Nette\Bridges\ApplicationLatte\Template;
use Nette\Security\User;

/**
 * The variables of every template that the layouts read: the current language (the switcher of the navigation) and the signed in
 * user (the link to the profile). Wired in `config/services.neon` on TemplateFactory::onCreate - composition instead of a base
 * presenter that sets them in beforeRender().
 */
class TemplateVariablesService
{
    public function __construct(
        private readonly Translator             $translator,
        private readonly EntityManagerDecorator $em,
        private readonly User                   $user,
    )
    {
    }

    public function add(Template $template) : void
    {
        if (!$template instanceof DefaultTemplate) {
            return;
        }

        $id = $this->user->getId();

        $template->currentLocale = $this->translator->getLocale();
        // |localDate and the other locale aware filters speak the language of the page, not always Czech
        $template->getLatte()->setLocale($this->translator->getLocale());
        $template->signedInUser = $this->user->isLoggedIn() && is_scalar($id) ? $this->signedInUser($id) : null;
    }

    private function signedInUser(int|string|float|bool $id) : ?UserEntity
    {
        try {
            return $this->em->getRepository(UserEntity::class)->find($id);
        } catch (DbalException | ORMException) {
            // the template of an error page must still render when the database (or the closed entity manager) is the error
            return null;
        }
    }
}
