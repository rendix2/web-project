<?php declare(strict_types=1);

namespace Tests\Support\Data\EntityMapping;

use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\GeneratedValue;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\Index;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\OneToMany;
use Doctrine\ORM\Mapping\OneToOne;
use Doctrine\ORM\Mapping\Table;
use Doctrine\ORM\Mapping\UniqueConstraint;

/**
 * Fixtures of EntityMappingRule: a line with `// expect: <identifier>` must be reported with exactly that identifier, no other line
 * may be reported (tests/Unit/EntityMappingRuleCest). Excluded from the analysis of the application.
 */
#[Entity()]
#[Table(name: 'good', options: ['comment' => 'A well mapped entity'])]
#[Index(name: 'K__good__createdAt', columns: ['createdAt'])]
#[UniqueConstraint(name: 'UK__good__code', columns: ['code'])]
class GoodEntity
{
    #[Column(name: 'id', type: Types::BIGINT, options: ['comment' => 'ID'])]
    #[Id()]
    #[GeneratedValue()]
    public int $id;

    #[Column(name: 'createdAt', type: Types::DATETIMETZ_IMMUTABLE, options: ['comment' => 'When it was created'])]
    public DateTimeImmutable $createdAt;

    #[Column(name: 'born', type: Types::DATE_IMMUTABLE, nullable: true, options: ['comment' => 'A date has no time of the day'])]
    public ?DateTimeImmutable $born;

    #[Column(name: 'code', type: Types::STRING, length: 32, options: ['comment' => 'A string has its length'])]
    public string $code;

    /** @var Collection<int, GoodEntity> */
    #[OneToMany(mappedBy: 'parent', targetEntity: self::class)]
    public Collection $children;

    #[ManyToOne(targetEntity: self::class)]
    #[JoinColumn(name: 'parentId', referencedColumnName: 'id', nullable: true, options: ['comment' => 'The parent'])]
    public ?GoodEntity $parent;

    #[OneToOne(targetEntity: self::class, mappedBy: 'parent')]
    public ?GoodEntity $child;

    public function __construct()
    {
        $this->children = new ArrayCollection();
        $this->born = null;
        $this->parent = null;
        $this->child = null;
    }
}
