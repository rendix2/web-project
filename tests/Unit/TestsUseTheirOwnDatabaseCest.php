<?php declare(strict_types=1);

namespace Tests\Unit;

use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use Nette\Utils\Strings;
use Tests\Support\UnitTester;

/**
 * No test works over the development database: every suite with a container takes the ONE config of the tests
 * (`config/codeception/local.neon`, which ends with `env/testDatabase.neon`), no suite asks the web server of the development, and no
 * web server turns into another environment by a file or a header of the request. (From alfred 14ce1674.)
 */
class TestsUseTheirOwnDatabaseCest
{
    public function everySuiteWithContainerUsesTheConfigOfTheTests(UnitTester $I) : void
    {
        $checked = 0;
        $tests = dirname(__DIR__);

        foreach (Finder::findFiles('*.suite.yml')->in($tests) as $file) {
            $suite = FileSystem::read($file->getPathname());

            if (!str_contains($suite, 'configFiles:')) {
                continue;
            }

            $I->assertNotNull(
                Strings::match($suite, '~configFiles:\s*\n(?:\s+- [^\n]+\n)*?\s+- \.\./\.\./config/codeception/local\.neon\n~'),
                $file->getBasename()
            );
            $I->assertStringNotContainsString('env/dev.neon', $suite, $file->getBasename() . ' must not name the dev config itself.');
            $checked++;
        }

        $I->assertGreaterThan(5, $checked);
    }

    public function theConfigOfTheTestsEndsWithTheTestDatabase(UnitTester $I) : void
    {
        $local = FileSystem::read(dirname(__DIR__, 2) . '/config/codeception/local.neon');

        $I->assertStringContainsString('- ../env/testDatabase.neon', $local);
        $I->assertGreaterThan(
            (int) strpos($local, '../env/dev.neon'),
            (int) strpos($local, '../env/testDatabase.neon'),
            'The test database comes AFTER the dev config, so it wins.',
        );
    }

    /**
     * A test that builds a container of its own must add testDatabase.neon too (alfred 2026-12-22: six did not and wrote into the
     * development database).
     */
    public function aTestThatBuildsItsOwnContainerAddsTheTestDatabase(UnitTester $I) : void
    {
        $tests = dirname(__DIR__);
        $builders = 0;

        foreach (Finder::findFiles('*.php')->from($tests)->exclude('_generated', '_output', 'Unit') as $file) {
            $source = FileSystem::read($file->getPathname());

            // `new Bootstrap()->boot()` builds the container of the application itself (which database: the variable APP_TEST_DB)
            if (!str_contains($source, 'new Configurator') && !str_contains($source, 'addConfig(') && !str_contains($source, '->boot(')) {
                continue;
            }

            $builders++;
            // the container of a suite (its `configFiles:`) already ends with the test database
            $I->assertTrue(
                str_contains($source, 'testDatabase.neon') || str_contains($source, "['configFiles']") || str_contains($source, 'APP_TEST_DB'),
                substr($file->getPathname(), strlen($tests) + 1),
            );
        }

        $I->assertGreaterThan(0, $builders, 'The scan found no test that builds a container: the guard would watch nothing.');
    }

    public function noWebServerBecomesAnotherEnvironmentByFile(UnitTester $I) : void
    {
        $files = ['.htaccess', 'www/.htaccess'];
        $checked = 0;

        foreach ($files as $file) {
            $path = dirname(__DIR__, 2) . '/' . $file;

            if (is_file($path)) {
                $I->assertStringNotContainsString('SetEnv', FileSystem::read($path), $file);
                $I->assertStringNotContainsString('APP_TEST_DB', FileSystem::read($path), $file);
                $checked++;
            }
        }

        $I->assertGreaterThan(0, $checked, 'No .htaccess was found: the guard would watch nothing.');
    }
}
