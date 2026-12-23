<?php declare(strict_types=1);

namespace Tests\Support\Data;

use App\Model\Entity\LanguageEntity;
use Doctrine\ORM\EntityManagerInterface;
use LogicException;

/**
 * The language a user made by a test gets (`users.language_id` is NOT NULL): the Czech one the migration made.
 */
class DefaultLanguage
{
    public function of(EntityManagerInterface $em) : LanguageEntity
    {
        $language = $em->getRepository(LanguageEntity::class)->findOneBy(['locale' => 'cs']);

        if ($language === null) {
            throw new LogicException('The language cs is not in the database (run the migrations).');
        }

        return $language;
    }
}
