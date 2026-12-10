<?php declare(strict_types=1);

namespace Tests\Support\Data\EntityMapping;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\Table;

/**
 * Fixtures of EntityMappingRule: a line with `// expect: <identifier>` must be reported with exactly that identifier, no other line
 * may be reported (tests/Unit/EntityMappingRuleCest). Excluded from the analysis of the application.
 */
#[Entity()]
#[Table(name: 'deprecatedIndexes', indexes: [], options: ['comment' => 'The indexes of #[Table] have no effect'])]
class DeprecatedTableIndexesEntity // expect: entity.indexName
{
    #[Column(name: 'id', type: Types::BIGINT, options: ['comment' => 'ID'])]
    #[Id()]
    public int $id;
}
