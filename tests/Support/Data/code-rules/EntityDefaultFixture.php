<?php declare(strict_types=1);

namespace Tests\Support\Data\CodeRules;

use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Nette\Application\Attributes\Persistent;

#[Entity]
class EntityDefaultFixture
{
    #[Column]
    /** expect: property.initialisedAtDeclaration */
    public int $mapped = 0;

    public int $notMapped = 0;

    #[Persistent]
    public string $backlink = '';
}
