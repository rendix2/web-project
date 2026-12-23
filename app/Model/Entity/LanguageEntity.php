<?php declare(strict_types=1);

namespace App\Model\Entity;

use App\Model\Repository\LanguageRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\GeneratedValue;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\Table;
use Doctrine\ORM\Mapping\UniqueConstraint;

/**
 * A language of the interface: a locale of `translation.locales.whitelist` (cs, en, sk).
 */
#[Entity(repositoryClass: LanguageRepository::class)]
#[Table(name: 'language', options: ['comment' => 'Languages of the interface'])]
#[UniqueConstraint(name: 'UK__Language__Locale', columns: ['locale'])]
class LanguageEntity
{
    #[Id()]
    #[GeneratedValue()]
    #[Column(type: Types::BIGINT, options: ['comment' => 'ID'])]
    public int $id;

    #[Column(type: Types::STRING, length: 512, options: ['comment' => 'Name of the language in itself'])]
    public string $name;

    #[Column(type: Types::STRING, length: 16, options: ['comment' => 'Locale of the translations'])]
    public string $locale;

    #[Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['comment' => 'Created at'])]
    public DateTimeImmutable $createdAt;

    #[Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true, options: ['comment' => 'Updated at'])]
    public ?DateTimeImmutable $updatedAt;

    public function __construct(DateTimeImmutable $now)
    {
        $this->createdAt = $now;
        $this->updatedAt = null;
    }
}
