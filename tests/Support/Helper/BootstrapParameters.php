<?php declare(strict_types=1);

namespace Tests\Support\Helper;

use App\Bootstrap;
use Codeception\Module;
use Contributte\Codeception\Module\NetteDIModule;
use Nette\Bootstrap\Configurator;

/**
 * The container of the tests gets the paths of the application from App\Bootstrap itself (no copy in a config), with the temp
 * directory of the suite. Listed after NetteDIModule in the suite yml. The path must be the real one: Nette does not expand
 * `%placeholders%` in the values of static parameters (a literal directory of that name would be created).
 */
class BootstrapParameters extends Module
{
    /**
     * @param array<mixed> $settings
     */
    public function _beforeSuite(array $settings = []) : void
    {
        $di = $this->getModule(NetteDIModule::class);
        assert($di instanceof NetteDIModule);

        $suiteDir = $settings['path'];
        $moduleTempDir = $di->_getConfig('tempDir');
        assert(is_string($suiteDir) && is_string($moduleTempDir));

        $tempDir = rtrim($suiteDir, '/') . '/' . $moduleTempDir;

        $di->onCreateConfigurator[] = static function (Configurator $configurator) use ($tempDir) : void {
            $configurator->addStaticParameters(new Bootstrap()->parameters($tempDir));
        };
    }
}
