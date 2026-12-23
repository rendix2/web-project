<?php declare(strict_types=1);

namespace Tests\Unit;

use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use Nette\Utils\Strings;
use Tests\Support\UnitTester;

/**
 * A migration changes the schema through the Schema API (`$schema->createTable()`, `getTable()->addColumn()`, `dropTable()`, ...),
 * never with a hand-written DDL (AGENTS.md "Migrations use the Schema API"): `addSql()` / `executeStatement()` is for DATA (an
 * UPDATE / DELETE that runs before the schema changes) and for what DBAL cannot express (`CREATE EXTENSION`, an expression index like
 * `lower(username)`, a `USING` conversion, a PL/pgSQL `DO` block), each with a comment saying why.
 *
 * Every string of a migration that is DDL is reported: CREATE / DROP TABLE, ALTER TABLE ... ADD / DROP / RENAME, CREATE INDEX on
 * plain columns. Allowed: `ALTER TABLE ... ALTER COLUMN ... TYPE ... USING`, `CREATE INDEX` on an expression, `DROP INDEX`, `CREATE
 * EXTENSION`, `ADD CONSTRAINT ... CHECK` (DBAL has no CHECK), `CREATE INDEX ... USING <method> (expression)` (DBAL has no index method), `DO $$ ... $$`, and all DML.
 *
 * @package Tests\Unit
 */
class MigrationsUseTheSchemaApiCest
{
    private const array Forbidden = [
        '~\bCREATE\s+(?:TEMPORARY\s+)?TABLE\b~i' => 'CREATE TABLE ($schema->createTable())',
        '~\bDROP\s+TABLE\b~i' => 'DROP TABLE ($schema->dropTable())',
        '~\bALTER\s+TABLE\b[^;]*?\b(?:ADD(?!\s+CONSTRAINT\s+\w+\s+CHECK\b)|DROP|RENAME)\b~is' => 'ALTER TABLE ... ADD / DROP / RENAME '
            . '(the Table API: addColumn(), dropColumn(), renameColumn(), addForeignKeyConstraint(), ...)',
        '~\bCREATE\s+(?:UNIQUE\s+)?INDEX\b(?![^;]*\bON\s+\S+(?:\s+USING\s+\w+)?\s*\(\s*\w+\s*\()~is'
            => 'CREATE INDEX on plain columns (addIndex() / addUniqueIndex())',
    ];

    public function theDetectorFindsHandWrittenDdl(UnitTester $I) : void
    {
        $I->assertCount(1, $this->violations("<?php \$this->addSql('CREATE TABLE person (id INT)');"));
        $I->assertCount(1, $this->violations("<?php \$this->addSql('ALTER TABLE person ADD COLUMN name VARCHAR(10)');"));
        $I->assertCount(1, $this->violations("<?php \$this->addSql('DROP TABLE person');"));
        $I->assertCount(1, $this->violations("<?php \$this->addSql('CREATE UNIQUE INDEX uk ON person (name)');"));
        $I->assertCount(1, $this->violations("<?php \$this->addSql(<<<'SQL'\n    ALTER TABLE person\n        DROP COLUMN name\n    SQL);"));
    }

    public function theDetectorAcceptsDataAndWhatDbalCannotExpress(UnitTester $I) : void
    {
        $I->assertSame([], $this->violations("<?php \$this->addSql('UPDATE person SET name = 1');"));
        $I->assertSame([], $this->violations("<?php \$this->addSql('CREATE EXTENSION IF NOT EXISTS unaccent');"));
        $I->assertSame([], $this->violations("<?php \$this->addSql('CREATE UNIQUE INDEX UK__user__username ON \"user\" (lower(username))');"));
        $I->assertSame([], $this->violations("<?php \$this->addSql('ALTER TABLE person ALTER COLUMN born TYPE timestamptz USING born::timestamptz');"));
        $I->assertSame([], $this->violations("<?php \$this->addSql('DROP INDEX IF EXISTS UK__user__username');"));
        $I->assertSame([], $this->violations("<?php \$this->addSql('ALTER TABLE person ADD CONSTRAINT CH__Person__Age CHECK (age > 0)');"));
        $I->assertSame([], $this->violations("<?php \$this->addSql(\"CREATE INDEX K__Person__Search ON person USING GIN (to_tsvector('simple', name))\");"));
        $I->assertCount(1, $this->violations("<?php \$this->addSql('ALTER TABLE person ADD CONSTRAINT UK__Person__Name UNIQUE (name)');"));
        $I->assertCount(1, $this->violations("<?php \$this->addSql('CREATE INDEX k ON person USING BTREE (name)');"));
        $I->assertSame(
            [],
            $this->violations("<?php \$this->addSql(<<<'SQL'\n    DO \$\$ BEGIN EXECUTE format('ALTER SEQUENCE %I AS BIGINT', 'x'); END \$\$\n    SQL);")
        );
        // a comment or a docblock is no SQL
        $I->assertSame([], $this->violations("<?php /** CREATE TABLE in a docblock */ // DROP TABLE in a comment\n"));
    }

    public function noMigrationWritesDdlByHand(UnitTester $I) : void
    {
        $directory = dirname(__DIR__, 2) . '/app/Database/Migrations';
        $found = [];
        $scanned = 0;

        foreach (Finder::findFiles('*.php')->in($directory) as $file) {
            $scanned++;

            foreach ($this->violations(FileSystem::read($file->getPathname())) as [$line, $what]) {
                $found[] = $file->getFilename() . ':' . $line . ' ' . $what;
            }
        }

        $I->assertGreaterThan(10, $scanned, 'The scan did not find the migrations.');
        $I->assertSame([], $found, "A migration writes DDL by hand (use the Schema API):\n" . implode("\n", $found));
    }

    /**
     * @return list<array{0: int, 1: string}> [line, what] of every string literal of the source that is a forbidden DDL
     */
    private function violations(string $source) : array
    {
        $found = [];

        foreach (token_get_all($source) as $token) {
            if (!is_array($token) || !in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)) {
                continue;
            }

            foreach (self::Forbidden as $pattern => $what) {
                if (Strings::match($token[1], $pattern) !== null) {
                    $found[] = [$token[2], $what];
                }
            }
        }

        return $found;
    }
}
