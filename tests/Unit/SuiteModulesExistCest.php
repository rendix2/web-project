<?php declare(strict_types=1);

namespace Tests\Unit;

use Symfony\Component\Yaml\Yaml;
use Tests\Support\UnitTester;

/**
 * Every module a suite enables exists: `codecept build` (run by `make phpstan`, CI and `composer coverage`) loads ALL suites
 * and stopped on tests/Api.suite.yml, a suite without tests that enabled a WireMock helper module this project never had
 * (copied from alfred).
 *
 * @package Tests\Unit
 */
class SuiteModulesExistCest
{
    public function everyEnabledModuleOfEverySuiteExists(UnitTester $I) : void
    {
        $suites = glob(dirname(__DIR__) . '/*.suite.yml');
        $I->assertNotFalse($suites);
        $I->assertGreaterThanOrEqual(4, count($suites), 'The suites were not found.');

        $missing = [];

        foreach ($suites as $suite) {
            $config = Yaml::parseFile($suite);
            $modules = is_array($config) && is_array($config['modules'] ?? null) && is_array($config['modules']['enabled'] ?? null)
                ? $config['modules']['enabled']
                : [];

            foreach ($modules as $module) {
                $name = is_array($module) ? array_key_first($module) : $module;

                if (!is_string($name)) {
                    $missing[] = basename($suite) . ': a module without a name';

                    continue;
                }

                if (!class_exists($name) && !class_exists('Codeception\\Module\\' . $name)) {
                    $missing[] = basename($suite) . ': ' . $name;
                }
            }
        }

        $I->assertSame([], $missing, 'A suite enables a module that does not exist.');
    }
}
