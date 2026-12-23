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
            } elseif (Strings::match($line, '~^\t.*(?:database:create|schema-tool:|migrations:migrate|fixtures:load)~') !== null) {
                $changing[] = $target;
            }
        }

        $I->assertContains('migrate', $changing);
        $I->assertSame([], array_values(array_diff($changing, $guarded)));
    }
}
