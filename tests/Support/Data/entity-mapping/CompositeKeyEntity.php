<?php declare(strict_types=1);

namespace Tests\Support\Data\EntityMapping;

use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\Table;

/**
 * Fixtures of EntityMappingRule: a line with `// expect: <identifier>` must be reported with exactly that identifier, no other line
 * may be reported (tests/Unit/EntityMappingRuleCest). Excluded from the analysis of the application.
 */
#[Entity()]
#[Table(name: 'composite', options: ['comment' => 'A composite key: an #[Id] on each part'])]
class CompositeKeyEntity
{
    #[ManyToOne(targetEntity: GoodEntity::class)]
    #[JoinColumn(name: 'firstId', referencedColumnName: 'id', nullable: false, options: ['comment' => 'First'])]
    #[Id()]
    public GoodEntity $first;

    #[ManyToOne(targetEntity: GoodEntity::class)]
    #[JoinColumn(name: 'secondId', referencedColumnName: 'id', nullable: false, options: ['comment' => 'Second'])]
    #[Id()]
    public GoodEntity $second;
}
