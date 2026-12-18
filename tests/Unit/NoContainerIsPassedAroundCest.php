<?php declare(strict_types=1);

namespace Tests\Unit;

use Tests\Support\UnitTester;

/**
 * No class of the application gets the DI container (AGENTS.md "No container"): it asks for the services it needs in its
 * constructor. Only the entry points create the container (Bootstrap, the PHPStan loader). The exception are the fixtures:
 * nettrine/fixtures creates them with `new` and hands them the container through its ContainerAwareInterface, that is its way.
 */
class NoContainerIsPassedAroundCest
{
    private const array ENTRY_POINTS = ['Bootstrap.php', 'PHPStan/object-manager.php', 'PHPStan/Codeception/GrabServiceReturnTypeExtension.php'];

    public function noClassOfTheApplicationUsesTheContainer(UnitTester $I) : void
    {
        $directory = dirname(__DIR__, 2) . '/app';
        $found = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }

            $relative = substr($file->getPathname(), strlen($directory) + 1);

            if (in_array($relative, self::ENTRY_POINTS, true) || str_starts_with($relative, 'Database/Fixtures/')) {
                continue;
            }

            $usesContainer = preg_match(
                '~Nette\\\\DI\\\\Container\b|ContainerInterface|ContainerAware|->getByType\(|->getService\(~',
                (string) file_get_contents($file->getPathname()),
            );

            if ($usesContainer === 1) {
                $found[] = $relative;
            }
        }

        $I->assertSame([], $found, "Inject the services, not the container:\n" . implode("\n", $found));
    }
}
