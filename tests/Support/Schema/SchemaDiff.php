<?php declare(strict_types=1);

namespace Tests\Support\Schema;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;

/**
 * What Doctrine would change on the database of an entity manager to make it match the entities
 * (`orm:schema-tool:update --dump-sql`, the same comparison `migrations:diff` makes). From family-tree. Used by SchemaInSyncCest
 * (the database of the tests) and MigrationsBuildTheSchemaCest (a scratch database built only by the migrations).
 */
class SchemaDiff
{
    /**
     * Tables that exist in the database without an entity, on purpose.
     */
    private const array TABLES_WITHOUT_ENTITY = [
        'migrations', // doctrine/migrations bookkeeping (nettrine.migrations.table in config/ext/nettrine.neon)
    ];

    /**
     * Statements that are not a difference of the schema: index NAMES are not compared here (Doctrine generates
     * IDX_<hash> names for the indexes of the ManyToMany join tables, the migrations name them K_...); the names are
     * checked by SchemaNamingCest, the existence and the columns of every index stay compared. (One blind spot, covered by
     * SchemaKeysAndIndexesCest: DBAL invents an IDX_<hash> index for a foreign key no index covers, so a missing
     * foreign key index comes out here only as such a rename.)
     */
    private const array IGNORED_STATEMENTS = [
        '/^ALTER INDEX \S+ RENAME TO \S+$/',
    ];

    /**
     * @return list<string> the statements Doctrine would run, empty when the database matches the entities
     */
    public function pendingStatements(EntityManagerInterface $em, SchemaSnapshot $schema) : array
    {
        $configuration = $em->getConnection()->getConfiguration();
        $previousFilter = $configuration->getSchemaAssetsFilter();

        // SchemaTool compares the entities with every table the filter lets through: without the filter the tables
        // without an entity would come out as DROP TABLE
        $configuration->setSchemaAssetsFilter(
            fn (mixed $asset) : bool => !$this->isTableWithoutEntity($asset) && (bool) $previousFilter($asset),
        );

        try {
            $statements = new SchemaTool($em)->getUpdateSchemaSql($schema->entities());
        } finally {
            $configuration->setSchemaAssetsFilter($previousFilter);
        }

        $pending = [];

        foreach ($statements as $statement) {
            $statement = rtrim(trim($statement), ';');

            if (!$this->matchesAny($statement, self::IGNORED_STATEMENTS)) {
                $pending[] = $statement;
            }
        }

        return $pending;
    }

    private function isTableWithoutEntity(mixed $asset) : bool
    {
        // DBAL 4 passes the asset name, possibly qualified by the schema ("public.migrations")
        if (!is_string($asset)) {
            return false;
        }

        $parts = explode('.', strtolower($asset));

        return in_array(end($parts), self::TABLES_WITHOUT_ENTITY, true);
    }

    /**
     * @param array<string> $patterns
     */
    private function matchesAny(string $statement, array $patterns) : bool
    {
        return array_any($patterns, fn (string $pattern) : bool => preg_match($pattern, $statement) === 1);
    }
}
