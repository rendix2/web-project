<?php declare(strict_types=1);

namespace Tests\Unit;

use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use Tests\Support\UnitTester;

/**
 * A filter is added to App\Latte\AppExtension, never one by one in a neon file (`addFilter`): such lists drift apart.
 *
 * @package Tests\Unit
 */
class LatteFiltersAreInTheExtensionCest
{
    public function noConfigurationAddsFilter(UnitTester $I) : void
    {
        $checked = 0;

        foreach (Finder::findFiles('*.neon')->from(dirname(__DIR__, 2) . '/config') as $file) {
            $I->assertStringNotContainsString('addFilter(', FileSystem::read($file->getPathname()), $file->getPathname());
            $checked++;
        }

        $I->assertGreaterThan(0, $checked);
    }
}
