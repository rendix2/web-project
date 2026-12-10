<?php declare(strict_types=1);

namespace Tests\Support\Data\EntityMapping;

use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\OneToMany;
use Doctrine\ORM\Mapping\Table;

/**
 * Fixtures of EntityMappingRule: a line with `// expect: <identifier>` must be reported with exactly that identifier, no other line
 * may be reported (tests/Unit/EntityMappingRuleCest). Excluded from the analysis of the application.
 */
#[Entity()]
#[Table(name: 'badDetails', options: ['comment' => 'Commented, so only the details are wrong'])]
class BadDetailsEntity
{
    #[Column(name: 'id', type: Types::BIGINT, options: ['comment' => 'ID'])]
    #[Id()]
    public int $id;

    #[ManyToOne(targetEntity: GoodEntity::class, fetch: 'EAGER')]
    #[JoinColumn(name: 'eagerId', referencedColumnName: 'id', nullable: true, options: ['comment' => 'Fetched EAGER'])]
    /** expect: entity.eagerFetch */
    public ?GoodEntity $eager;

    /** @var Collection<int, GoodEntity> */
    #[OneToMany(mappedBy: 'parent', targetEntity: GoodEntity::class)]
    /** expect: entity.collectionNotInitialised */
    public Collection $children;

    #[Column(name: 'note', type: Types::STRING, length: 64, nullable: true, options: ['comment' => 'Nullable, not assigned'])]
    /** expect: entity.nullableNotInitialised */
    public ?string $note;

    #[Column(name: 's', type: Types::STRING, options: ['comment' => 'A string without a length'])]
    /** expect: entity.stringWithoutLength */
    public string $withoutLength;

    #[Column(type: Types::INTEGER, options: ['comment' => 'A column without its name'])]
    /** expect: entity.nameNotExplicit */
    public int $withoutName;

    #[Column(name: 'u', type: Types::STRING, length: 10, unique: true, options: ['comment' => 'unique: true gives a generated name'])]
    /** expect: entity.indexName */
    public string $unique;

    public function __construct()
    {
        $this->eager = null;
    }
}
