<?php declare(strict_types=1);

namespace App\Service;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\LanguageEntity;
use Contributte\Translation\Translator;
use LogicException;

/**
 * The language a new user gets (`users.language_id` is NOT NULL): the default locale of the translator (`translation.locales.default`).
 */
class DefaultLanguageService
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly Translator $translator,
    )
    {
    }

    public function get() : LanguageEntity
    {
        $locale = $this->translator->getDefaultLocale();
        $language = $this->em
            ->getRepository(LanguageEntity::class)
            ->findOneBy(['locale' => $locale]);

        if ($language === null) {
            throw new LogicException('The default language "' . $locale . '" is not in the database.');
        }

        return $language;
    }
}
