<?php declare(strict_types=1);

namespace Tests\Unit;

use Nette\Utils\FileSystem;
use Nette\Utils\Strings;
use Tests\Support\UnitTester;

/**
 * Every run and every suite has its own output directory. A shared tests/_output and `codecept clean` emptied it, so one run lost the
 * reports of the others (2026-12-22). (From bb.)
 */
class SuitesKeepTheirOwnOutputCest
{
    public function noTargetEmptiesTheOutput(UnitTester $I) : void
    {
        $makefile = FileSystem::read(dirname(__DIR__, 2) . '/Makefile');

        $I->assertSame([], Strings::matchAll($makefile, '~^\t.*codecept clean.*$~m'));
    }

    public function everyRunOfSuiteNamesItsOutput(UnitTester $I) : void
    {
        // a recipe continued with a backslash is ONE command
        $makefile = Strings::replace(FileSystem::read(dirname(__DIR__, 2) . '/Makefile'), '~\\\\\n\s*~', ' ');
        $runs = Strings::matchAll($makefile, '~^\t.*vendor/bin/codecept run.*$~m');
        $shared = [];

        foreach ($runs as $run) {
            // the output is the directory of THIS run (`$(RUN)`, `tests/_output/latest`), never the shared `tests/_output` itself
            $ownOutput = Strings::match($run[0], '~paths: output: (?:tests/_output/(?:\$\(RUN\)|latest)/|\$\(CURDIR\)/\$\(INFECTION_COVERAGE\))~');

            if (!str_contains($run[0], 'suite-output') && $ownOutput === null) {
                $shared[] = Strings::trim($run[0]);
            }
        }

        $I->assertNotSame([], $runs);
        $I->assertSame([], $shared);
    }

    public function onlyCleanOutputDeletesOldRunsAndKeepsTheNewestTen(UnitTester $I) : void
    {
        $makefile = FileSystem::read(dirname(__DIR__, 2) . '/Makefile');
        $deleting = Strings::matchAll($makefile, '~^\t.*(?:\brm\b.*tests/_output|tests/_output.*\brm\b).*$~m');

        $I->assertCount(1, $deleting);
        $I->assertStringContainsString('head -n -$(or $(KEEP),10)', $deleting[0][0]);
        $I->assertNotNull(Strings::match($makefile, '~^clean-output:.*\n\t@ls -1d tests/_output/~m'));
    }
}
