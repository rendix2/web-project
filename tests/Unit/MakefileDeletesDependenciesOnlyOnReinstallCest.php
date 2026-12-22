<?php declare(strict_types=1);

namespace Tests\Unit;

use Nette\Utils\FileSystem;
use Nette\Utils\Strings;
use Tests\Support\UnitTester;

/**
 * `make dev` / `prod` / `dirs-build` used to delete vendor, node_modules and temp (`prod` right after installing them).
 * Only the target `clean` deletes them, and only `reinstall` depends on it.
 * The recipe of `clean` only deletes: a `chmod 777 temp/web/cache` after `rm -rf temp` failed on a directory that no longer existed
 * (found 2026-12-22 by the worker of bb), the permissions are set by `chmod-dirs` after `create-dirs` made the directories again.
 */
class MakefileDeletesDependenciesOnlyOnReinstallCest
{
    public function onlyCleanDeletesAndOnlyReinstallRunsIt(UnitTester $I) : void
    {
        $deleting = [];
        $requiringClean = [];
        $target = '';

        foreach (Strings::split(FileSystem::read(dirname(__DIR__, 2) . '/Makefile'), '~\n~') as $line) {
            $rule = Strings::match($line, '~^([\w-]+):(?!=)(.*)$~');

            if ($rule !== null) {
                $target = $rule[1];

                if (Strings::match($rule[2], '~(?<![\w-])clean(?![\w-])~') !== null) {
                    $requiringClean[] = $target;
                }
            } elseif (Strings::match($line, '~^\t.*(?:\brm\b|\$\(RM\)).*\s(?:vendor|node_modules|temp)/?(?:\s|$)~') !== null) {
                $deleting[] = $target;
            }
        }

        $I->assertSame(['clean'], array_values(array_unique($deleting)));
        $I->assertSame(['reinstall'], $requiringClean);
    }

    public function cleanOnlyDeletes(UnitTester $I) : void
    {
        $recipe = [];
        $inClean = false;

        foreach (Strings::split(FileSystem::read(dirname(__DIR__, 2) . '/Makefile'), '~\n~') as $line) {
            if (Strings::match($line, '~^clean:~') !== null) {
                $inClean = true;
            } elseif (Strings::match($line, '~^[\w-]+:~') !== null) {
                $inClean = false;
            } elseif ($inClean && Strings::match($line, '~^\t\S~') !== null) {
                $recipe[] = Strings::trim($line);
            }
        }

        $I->assertSame(['rm -rf temp vendor node_modules'], $recipe);
    }
}
