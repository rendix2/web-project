<?php declare(strict_types=1);

namespace Tests\Integration\Schema;

use App\Database\EntityManagerDecorator;
use Doctrine\ORM\Tools\SchemaValidator;
use Tests\Support\IntegrationTester;
use Tests\Support\Schema\SchemaDiff;
use Tests\Support\Schema\SchemaSnapshot;

/**
 * The database built by the migrations is exactly what the entities describe: Doctrine has no change to propose
 * (`orm:schema-tool:update --dump-sql` is empty). This one comparison covers the tables, columns, types, lengths,
 * precision / scale, nullability, defaults, comments, primary keys, unique and plain indexes, foreign keys with their
 * ON DELETE and the ManyToMany join tables - in both directions (missing in the database AND extra in the database).
 * The other Cests of this folder check only what the comparison cannot see (naming, conventions, PHP types).
 */
class SchemaInSyncCest
{
    private SchemaSnapshot $schema;

    public function _before(IntegrationTester $I) : void
    {
        if (!isset($this->schema)) {
            $this->schema = new SchemaSnapshot($I->grabService(EntityManagerDecorator::class));
        }
    }

    public function mappingIsValid(IntegrationTester $I) : void
    {
        $errors = new SchemaValidator($I->grabService(EntityManagerDecorator::class))->validateMapping();

        $messages = [];
        foreach ($errors as $class => $issues) {
            foreach ($issues as $issue) {
                $messages[] = substr((string) strrchr('\\' . $class, '\\'), 1) . ': ' . $issue;
            }
        }

        $I->assertSame([], $messages, 'The Doctrine mapping is invalid.');
    }

    public function databaseMatchesTheEntities(IntegrationTester $I) : void
    {
        $em = $I->grabService(EntityManagerDecorator::class);

        $I->assertSame(
            [],
            new SchemaDiff()->pendingStatements($em, $this->schema),
            'The database differs from the entities (expected no change, got the statements Doctrine would run).',
        );
    }
}
