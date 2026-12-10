<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Bootstrap;
use Codeception\Attribute\Group;
use Contributte\Codeception\Module\NetteDIModule;
use Nette\Bootstrap\Configurator;
use Nette\DI\Container;
use Nette\Utils\FileSystem;
use Symfony\Component\Yaml\Yaml;
use Tests\Support\IntegrationTester;
use WeakReference;

/**
 * The Integration suite builds a new DI container for every test, all in one PHP process. Containers are built here the way
 * NetteDIModule builds them (an emptied temp dir, the config files and the debug mode of tests/Integration.suite.yml).
 */
#[Group('regression')]
class ContainerIsReleasedCest
{
    /**
     * Containers piled up in memory (2026-12-02, found in alfred, where the suite ran out of memory): every container added its
     * panels to the one static Tracy bar of the process, and some panels hold their whole container.
     *
     * The previous container is asked, not the newest one: Tracy's static services may still hold the LAST container, the next
     * one replaces it, so that one never piles up.
     */
    public function aContainerIsFreedWhenTheNextOneIsBuilt(IntegrationTester $I) : void
    {
        $previous = WeakReference::create($this->createContainer());
        $this->createContainer();
        gc_collect_cycles();

        $I->assertNull($previous->get(), 'The previous container stays in memory: something global still holds it.');
    }

    /**
     * The second cause (2026-12-02): in debug mode the emptied temp dir made every test compile and declare a
     * new container class, and PHP never frees a class.
     */
    public function theContainerClassIsNotDeclaredAgainForEveryTest(IntegrationTester $I) : void
    {
        $first = $this->createContainer()::class;
        $second = $this->createContainer()::class;

        $I->assertSame($first, $second);
    }

    private function createContainer() : Container
    {
        $root = dirname(__DIR__, 2);
        /** @var array{modules: array{enabled: list<string|array<string, array{appDir: string, wwwDir: string, configFiles: list<string>, debugMode: bool}>>}} $suite */
        $suite = Yaml::parseFile($root . '/tests/Integration.suite.yml');
        $module = array_merge(...array_values(array_filter($suite['modules']['enabled'], is_array(...))))[NetteDIModule::class];

        $tempDir = $root . '/temp/codeception/container-is-released';
        FileSystem::delete($tempDir);
        FileSystem::createDir($tempDir);

        $configurator = new Configurator();
        $configurator->setDebugMode($module['debugMode']);
        $configurator->enableTracy($root . '/log/codeception');
        $configurator->addStaticParameters(
            [
                'appDir' => __DIR__ . '/' . $module['appDir'],
                'wwwDir' => __DIR__ . '/' . $module['wwwDir'],
            ],
        );
        $configurator->setTempDirectory($tempDir);
        // like Tests\Support\Helper\BootstrapParameters of the suite
        $configurator->addStaticParameters(new Bootstrap()->parameters($tempDir));

        foreach ($module['configFiles'] as $file) {
            $configurator->addConfig(__DIR__ . '/' . $file);
        }

        return $configurator->createContainer();
    }
}
