<?php declare(strict_types=1);

namespace Tests\Integration\Schema;

use App\Database\EntityManagerDecorator;
use Tests\Support\IntegrationTester;
use Tests\Support\Schema\SchemaSnapshot;

/**
 * The comment of a TABLE: `orm:schema-tool:update --dump-sql` does not see a different one (found by family-tree 2026-12-22: a test with
 * another text passed, and `$schema->getTable()->setComment()` in a migration changed nothing in the database), so the text of
 * `#[Table(options: ['comment' => ...])]` and the one in the database are compared here.
 */
class SchemaTableCommentsCest
{
    private SchemaSnapshot $schema;

    public function _before(IntegrationTester $I) : void
    {
        if (!isset($this->schema)) {
            $this->schema = new SchemaSnapshot($I->grabService(EntityManagerDecorator::class));
        }
    }

    public function theCommentOfEveryTableIsTheOneOfItsEntity(IntegrationTester $I) : void
    {
        $wrong = [];

        foreach ($this->schema->entities() as $meta) {
            $table = $this->schema->tables()[$meta->getTableName()] ?? null;

            // a table that is missing is a failure, not something to skip (the guard would watch nothing)
            if ($table === null) {
                $wrong[] = $meta->getTableName() . ': the table does not exist in the database';

                continue;
            }

            $expected = $meta->table['options']['comment'] ?? null;

            if ($table->getComment() !== $expected) {
                $wrong[] = $meta->getTableName() . ': the entity says ' . var_export($expected, true) . ', the database ' . var_export(
                    $table->getComment(),
                    true
                );
            }
        }

        $I->assertSame([], $wrong, 'The comment of a table differs between the entity and the database (COMMENT ON TABLE in a migration).');
    }
}
