<?php declare(strict_types=1);

namespace Tests\Support\Data\EntityMapping;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping\Column;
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
#[Table(name: 'bad')]
class BadEntity // expect: entity.tableWithoutComment
{
    #[Column(name: 'id', type: Types::BIGINT, options: ['comment' => 'ID'])]
    #[Id()]
    public int $id;

    #[Column(name: 'a', type: Types::DATETIME_IMMUTABLE, options: ['comment' => 'A time without a zone'])]
    /** expect: entity.dateTimeWithoutZone */
    public DateTimeImmutable $withoutZone;

    #[Column(name: 'b', type: Types::INTEGER, options: ['comment' => 'Initialised at the declaration'])]
    /** expect: entity.propertyInitialisedAtDeclaration */
    public int $initialised = 0;

    #[Column(name: 'd', type: Types::STRING, length: 32)]
    /** expect: entity.columnWithoutComment */
    public string $withoutComment;

    #[ManyToOne(targetEntity: GoodEntity::class)]
    #[JoinColumn(name: 'goodId', referencedColumnName: 'id', nullable: true)]
    /** expect: entity.columnWithoutComment */
    public ?GoodEntity $joinWithoutComment;

    #[ManyToOne(targetEntity: GoodEntity::class)]
    /** expect: entity.columnWithoutComment */
    public ?GoodEntity $withoutJoinColumn;

    #[Column(name: 'e', type: Types::STRING, length: 32, options: ['comment' => ' '])]
    /** expect: entity.columnWithoutComment */
    public string $blankComment;

    #[Column(name: 'c', type: Types::INTEGER, options: ['comment' => 'Not public'])]
    /** expect: entity.propertyNotPublic */
    protected int $hidden;

    public function __construct()
    {
        $this->joinWithoutComment = null;
        $this->withoutJoinColumn = null;
    }
}
