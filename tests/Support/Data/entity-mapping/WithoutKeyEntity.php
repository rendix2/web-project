<?php declare(strict_types=1);

namespace Tests\Support\Data\EntityMapping;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Table;

/**
 * Fixtures of EntityMappingRule: a line with `// expect: <identifier>` must be reported with exactly that identifier, no other line
 * may be reported (tests/Unit/EntityMappingRuleCest). Excluded from the analysis of the application.
 */
#[Entity()]
#[Table(name: 'nokey', options: ['comment' => 'No primary key'])]
class WithoutKeyEntity // expect: entity.withoutPrimaryKey
{
    #[Column(name: 'a', type: Types::STRING, length: 16, options: ['comment' => 'Just a column'])]
    public string $a;
}
