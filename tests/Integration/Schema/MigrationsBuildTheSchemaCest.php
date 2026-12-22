<?php declare(strict_types=1);

namespace Tests\Integration\Schema;

use App\Database\EntityManagerDecorator;
use Codeception\Attribute\Group;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\Configuration\Connection\ExistingConnection;
use Doctrine\Migrations\Configuration\Migration\ConfigurationArray;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Metadata\AvailableMigration;
use Doctrine\Migrations\Metadata\ExecutedMigration;
use Doctrine\Migrations\MigratorConfiguration;
use Doctrine\Migrations\Version\Version;
use Doctrine\ORM\EntityManager;
use ReflectionMethod;
use Tests\Support\IntegrationTester;
use Tests\Support\Schema\SchemaDiff;
use Tests\Support\Schema\SchemaSnapshot;
use Throwable;

/**
 * The migrations alone build the schema of the entities (from family-tree, 2026-12-22):
 *  - every migration is executed on the database of the tests (`migrations:status` has nothing new),
 *  - on an EMPTY scratch database the migrations run up one by one; every migration that has a down() is reverted right after its
 *    up() (the schema must be the one before it again) and applied again (the schema must be the one after it again),
 *  - at the end Doctrine has no change to propose for the scratch database (`migrations:diff` would generate nothing).
 *
 * The scratch database (`web_project_migrations_test`) is created and dropped by the test, the database of the tests is never touched.
 *  */
// serial (`make test-parallel`): creates and drops a database
#[Group('serial')]
#[Group('migrations')]
class MigrationsBuildTheSchemaCest
{
    private const string MigrationsNamespace = 'App\\Database\\Migrations';

    private const string ScratchDatabase = 'web_project_migrations_test';

    private EntityManagerDecorator $em;

    private ?Connection $scratch;

    public function _before(IntegrationTester $I) : void
    {
        $this->em = $I->grabService(EntityManagerDecorator::class);
        $this->scratch = null;
    }

    public function _after() : void
    {
        $this->dropScratchDatabase();
    }

    public function everyMigrationIsExecuted(IntegrationTester $I) : void
    {
        $factory = $this->factory($this->em->getConnection());
        $factory->getMetadataStorage()->ensureInitialized();

        $statusCalculator = $factory->getMigrationStatusCalculator();

        $I->assertSame([], $this->versions($statusCalculator->getNewMigrations()->getItems()), 'Migrations not executed (make migrate).');
        $I->assertSame([], $this->versions($statusCalculator->getExecutedUnavailableMigrations()->getItems()), 'Executed migrations without their class.');
    }

    public function migrationsBuildTheEntitiesFromAnEmptyDatabaseAndRevertCleanly(IntegrationTester $I) : void
    {
        $scratch = $this->createScratchDatabase();

        $factory = $this->factory($scratch);
        $factory->getMetadataStorage()->ensureInitialized();
        $versions = [];

        foreach ($factory->getMigrationRepository()->getMigrations()->getItems() as $migration) {
            $versions[] = (string) $migration->getVersion();
        }

        // the order of the library is not guaranteed (found by bb): the versions are timestamps, they go in time order
        sort($versions);

        $I->assertGreaterThan(20, count($versions), 'The migrations were not found.');

        $problems = [];
        $previous = '0';

        foreach ($versions as $version) {
            $before = $this->schema($scratch);
            $this->migrate($scratch, $version);
            $after = $this->schema($scratch);

            if ($this->isReversible($version)) {
                try {
                    $this->migrate($scratch, $previous);
                    $problems[] = $this->difference($scratch, $before, $this->schema($scratch), $version . ' down() does not restore the schema before up()');

                    $this->migrate($scratch, $version);
                    $problems[] = $this->difference($scratch, $after, $this->schema($scratch), $version . ' up() after down() gives another schema');
                } catch (Throwable $exception) {
                    $problems[] = $version . ' down() + up() failed: ' . $exception->getMessage();
                    // the migrations of PostgreSQL run in a transaction: the failed step was rolled back, continue from $version
                    $this->migrate($scratch, $version);
                }
            }

            $previous = $version;
        }

        $I->assertSame(
            [],
            array_values(array_filter($problems, static fn (?string $problem) : bool => $problem !== null)),
            'A migration does not revert cleanly.',
        );

        // the mapping of the application on the scratch connection
        $scratchEm = new EntityManager($scratch, $this->em->getConfiguration());

        $I->assertSame(
            [],
            new SchemaDiff()->pendingStatements($scratchEm, new SchemaSnapshot($scratchEm)),
            'The migrations alone do not build the schema of the entities (expected no change on the scratch database).',
        );
    }

    /**
     * Migrates the database up or down to the version ('0' = before the first migration), with a fresh factory: an executed
     * migration object is frozen.
     */
    private function migrate(Connection $connection, string $version) : void
    {
        $factory = $this->factory($connection);
        $factory->getMetadataStorage()->ensureInitialized();

        $plan = $factory->getMigrationPlanCalculator()->getPlanUntilVersion(new Version($version));

        $factory->getMigrator()
            ->migrate(
                $plan,
                (new MigratorConfiguration())->setAllOrNothing(false)->setTimeAllQueries(false),
            );
    }

    /**
     * The settings of config/ext/nettrine.neon (table migrations, column version).
     */
    private function factory(Connection $connection) : DependencyFactory
    {
        return DependencyFactory::fromConnection(
            new ConfigurationArray(
                [
                    'table_storage' => [
                        'table_name' => 'migrations',
                        'version_column_name' => 'version',
                    ],
                    'migrations_paths' => [
                        self::MigrationsNamespace => dirname(__DIR__, 3) . '/app/Database/Migrations',
                    ],
                ],
            ),
            new ExistingConnection($connection),
        );
    }

    /**
     * A migration with its own down() that does not throw IrreversibleMigration.
     */
    private function isReversible(string $version) : bool
    {
        if (!class_exists($version)) {
            return false;
        }

        $down = new ReflectionMethod($version, 'down');
        $file = $down->getFileName();

        return $down->getDeclaringClass()->getName() === $version
            && $file !== false
            && !str_contains((string) file_get_contents($file), 'throwIrreversibleMigrationException');
    }

    /**
     * @param iterable<AvailableMigration|ExecutedMigration> $migrations
     * @return list<string>
     */
    private function versions(iterable $migrations) : array
    {
        $versions = [];

        foreach ($migrations as $migration) {
            $versions[] = (string) $migration->getVersion();
        }

        return $versions;
    }

    private function schema(Connection $connection) : Schema
    {
        return $connection->createSchemaManager()->introspectSchema();
    }

    private function difference(Connection $connection, Schema $expected, Schema $actual, string $message) : ?string
    {
        $diff = $connection->createSchemaManager()->createComparator()->compareSchemas($expected, $actual);

        if ($diff->isEmpty()) {
            return null;
        }

        return $message . ': ' . implode('; ', $connection->getDatabasePlatform()->getAlterSchemaSQL($diff));
    }

    private function createScratchDatabase() : Connection
    {
        $this->dropScratchDatabase();
        $this->em->getConnection()->createSchemaManager()->createDatabase(self::ScratchDatabase);

        // the server and the credentials of the database of the tests; a plain DBAL connection (a new Configuration: without
        // the driver middlewares and the connection class of Nettrine)
        $parameters = $this->em->getConnection()->getParams();
        $port = $parameters['port'] ?? null;

        $this->scratch = DriverManager::getConnection(
            [
                'driver' => 'pdo_pgsql',
                'host' => $this->text($parameters['host'] ?? null),
                'port' => is_numeric($port) ? (int) $port : 5432,
                'user' => $this->text($parameters['user'] ?? null),
                'password' => $this->text($parameters['password'] ?? null),
                'dbname' => self::ScratchDatabase,
            ],
            new Configuration(),
        );

        // the mapping of config/ext/nettrine.neon (`typesMapping`): without it DBAL reads an INET column as a string and every diff
        // proposes "ALTER ... TYPE INET"
        $this->scratch->getDatabasePlatform()->registerDoctrineTypeMapping('inet', 'ip_address');

        return $this->scratch;
    }

    private function text(mixed $value) : string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private function dropScratchDatabase() : void
    {
        $this->scratch?->close();
        $this->scratch = null;

        $schemaManager = $this->em->getConnection()->createSchemaManager();

        foreach ($schemaManager->introspectDatabaseNames() as $name) {
            if ($name->getIdentifier()->getValue() === self::ScratchDatabase) {
                $schemaManager->dropDatabase(self::ScratchDatabase);
            }
        }
    }
}
