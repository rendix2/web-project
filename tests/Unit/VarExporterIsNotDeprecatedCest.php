<?php declare(strict_types=1);

namespace Tests\Unit;

use Tests\Support\UnitTester;

/**
 * Doctrine generates its proxies through symfony/var-exporter. A version with a deprecation of the current PHP answers the first
 * request that needs a proxy with a 500 (tracy.strictMode): `"symfony/var-exporter": "7"` in composer.json installed 7.0.0 only.
 */
class VarExporterIsNotDeprecatedCest
{
    public function theProxyHelperCompilesWithoutDeprecation(UnitTester $I) : void
    {
        $file = dirname(__DIR__, 2) . '/vendor/symfony/var-exporter/ProxyHelper.php';
        $I->assertFileExists($file);

        $output = [];
        exec(escapeshellarg(PHP_BINARY) . ' -d error_reporting=-1 -d display_errors=1 -l ' . escapeshellarg($file) . ' 2>&1', $output);

        $I->assertStringNotContainsString('Deprecated', implode("\n", $output));
    }
}
