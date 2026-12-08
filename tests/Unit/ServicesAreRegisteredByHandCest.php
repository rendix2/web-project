<?php declare(strict_types=1);

namespace Tests\Unit;

use Tests\Support\UnitTester;

/**
 * Decided by the user: no `search:`, every service has its own line in app/DI/ServicesExtension. The search loaded every class
 * of app/ - one of them needs PHPStan and every page of the production image was a 500 (2026-12-08).
 */
class ServicesAreRegisteredByHandCest
{
    public function noConfigSearchesForServices(UnitTester $I) : void
    {
        $root = dirname(__DIR__, 2) . '/config/';
        $files = glob($root . '{*,*/*}.neon', GLOB_BRACE);
        $I->assertNotSame([], $files);

        $searching = [];

        foreach ($files as $file) {
            if (preg_match('~^search:~m', (string) file_get_contents($file)) === 1) {
                $searching[] = str_replace($root, '', $file);
            }
        }

        $I->assertSame([], $searching);
    }
}
