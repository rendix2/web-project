<?php declare(strict_types=1);

namespace Tests\Integration\Schema;

use App\Database\EntityManagerDecorator;
use Doctrine\ORM\Mapping\InverseSideMapping;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\OwningSideMapping;
use ReflectionClass;
use Tests\Support\IntegrationTester;
use Tests\Support\Schema\SchemaSnapshot;

/**
 * Project conventions for the ManyToOne associations; the schema they produce (join column, foreign key, ON DELETE)
 * is compared by SchemaInSyncCest, the PHP nullability by SchemaTypesCest.
 */
class SchemaAssociationsCest
{
    private SchemaSnapshot $schema;

    public function _before(IntegrationTester $I) : void
    {
        if (!isset($this->schema)) {
            $this->schema = new SchemaSnapshot($I->grabService(EntityManagerDecorator::class));
        }
    }

    /**
     * Without #[JoinColumn] Doctrine silently uses its defaults (nullable, no ON DELETE): the attribute makes the choice visible.
     */
    public function manyToOneDeclaresItsJoinColumn(IntegrationTester $I) : void
    {
        $missing = [];
        foreach ($this->schema->entities() as $meta) {
            $class = new ReflectionClass($meta->getName());
            foreach ($meta->associationMappings as $field => $association) {
                if ($association->isManyToOne() && $class->getProperty($field)->getAttributes(JoinColumn::class) === []) {
                    $missing[] = $this->schema->label($meta, $field) . ': expected #[JoinColumn] on the #[ManyToOne], got none';
                }
            }
        }

        $I->assertSame([], $missing, 'ManyToOne associations without #[JoinColumn].');
    }

    public function manyToOneCascadesPersist(IntegrationTester $I) : void
    {
        $missing = [];
        foreach ($this->schema->entities() as $meta) {
            foreach ($meta->associationMappings as $field => $association) {
                if ($association->isManyToOne() && !$association->isCascadePersist()) {
                    $missing[] = $this->schema->label($meta, $field) . ": expected cascade ['persist'], got ["
                        . implode(', ', $association->cascade) . ']';
                }
            }
        }

        $I->assertSame([], $missing, 'ManyToOne associations without cascade persist.');
    }

    /**
     * Both sides of a bidirectional association name each other: `inversedBy` of the owning side is a field of the target entity whose
     * `mappedBy` is the owning field, and the other way round (a typo is a silent one-sided association: the collection is never filled).
     */
    public function bothSidesOfAnAssociationNameEachOther(IntegrationTester $I) : void
    {
        $em = $I->grabService(EntityManagerDecorator::class);
        $problems = [];
        foreach ($this->schema->entities() as $meta) {
            foreach ($meta->associationMappings as $field => $association) {
                $label = $this->schema->label($meta, $field);
                $inversedBy = $association instanceof OwningSideMapping ? $association->inversedBy : null;
                $mappedBy = $association instanceof InverseSideMapping ? $association->mappedBy : null;
                $other = $inversedBy ?? $mappedBy;

                if ($other === null) {
                    continue;
                }

                $targetMeta = $em->getClassMetadata($association->targetEntity);

                if (!isset($targetMeta->associationMappings[$other])) {
                    $problems[] = $label . ': ' . $association->targetEntity . ' has no association ' . $other;

                    continue;
                }

                $back = $targetMeta->associationMappings[$other];
                $backName = null;

                if ($inversedBy !== null && $back instanceof InverseSideMapping) {
                    $backName = $back->mappedBy;
                }

                if ($mappedBy !== null && $back instanceof OwningSideMapping) {
                    $backName = $back->inversedBy;
                }

                if ($back->targetEntity !== $meta->getName() || $backName !== $field) {
                    $problems[] = $label . ': ' . $association->targetEntity . '::' . $other . ' does not point back to ' . $field;
                }
            }
        }

        $I->assertSame([], $problems, 'Associations whose two sides do not name each other.');
    }
}
