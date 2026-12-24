<?php declare(strict_types=1);

namespace Tests\Unit;

use Nette\Utils\FileSystem;
use Nette\Utils\Strings;
use Tests\Support\UnitTester;

/**
 * A target that changes the database (create, drop, migrate, fixtures) refuses to run in the production image: it depends on
 * `guard-not-production`, which looks for the marker file prod.Dockerfile writes. (From bb: `make migrate` did not, 2026-12-22.)
 */
class MakefileGuardsDatabaseTargetsCest
{
    public function everyTargetThatChangesTheDatabaseIsGuarded(UnitTester $I) : void
    {
        $guarded = [];
        $changing = [];
        $target = '';

        foreach (Strings::split(FileSystem::read(dirname(__DIR__, 2) . '/Makefile'), '~\n~') as $line) {
            $rule = Strings::match($line, '~^([\w-]+):(?!=)(.*)$~');

            if ($rule !== null) {
                $target = $rule[1];

                if (str_contains($rule[2], 'guard-not-production')) {
                    $guarded[] = $target;
                }
            } else {
                $changesDatabase = Strings::match(
                    $line,
                    '~^\t.*(?:database:create|database:drop|schema-tool:|migrations:migrate|fixtures:load|create-test-database\.php)~',
                );

                if ($changesDatabase !== null) {
                    $changing[] = $target;
                }
            }
        }

        $I->assertContains('migrate', $changing);
        $I->assertContains('test-database', $changing, 'bin/create-test-database.php drops and creates a database.');
        // the ONE target that may migrate the production database (a deploy runs it, decided by the user 2026-12-23): everything else is refused in the production image
        $productionTargets = ['migrate'];
        $I->assertSame([], array_values(array_diff($changing, $guarded, $productionTargets)));
    }

    /**
     * `make migrate` runs on production too (decided by the user 2026-12-23), so it ONLY runs the migrations and then deletes the
     * Doctrine cache of the old mapping (decided by the user 2026-12-24): it never drops, creates,
     * truncates or loads fixtures into a database, and it does not call another target.
     */
    public function migrateOnlyRunsTheMigrations(UnitTester $I) : void
    {
        $makefile = FileSystem::read(dirname(__DIR__, 2) . '/Makefile');
        $recipe = Strings::match($makefile, '~^migrate:([^\n]*)\n((?:\t[^\n]*\n?)+)~m');

        $I->assertNotNull($recipe, 'The Makefile has no target migrate.');
        $I->assertSame('', trim($recipe[1]), 'migrate has no prerequisite (no other target runs before it).');
        $expected = [
            "\t\$(PHP) bin/console migrations:migrate --no-interaction",
            "\t\$(PHP) bin/console orm:clear-cache:metadata",
            "\t\$(PHP) bin/console orm:clear-cache:query",
        ];
        $I->assertSame(implode("\n", $expected), rtrim($recipe[2]), 'migrate is the migrations, the clearing of the Doctrine cache and nothing else.');
    }
}
