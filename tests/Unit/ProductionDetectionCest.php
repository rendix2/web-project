<?php declare(strict_types=1);

namespace Tests\Unit;

use App\Bootstrap;
use Tests\Support\UnitTester;

/**
 * Production = the marker file of the production image, nothing else (no Host header, no IP). Outside production Tracy is on.
 * (From alfred, where a detection by the host showed Tracy in production.)
 */
class ProductionDetectionCest
{
    public function theImageWithTheMarkerIsProduction(UnitTester $I) : void
    {
        $I->assertTrue((new Bootstrap(__FILE__))->isProduction());
    }

    public function withoutTheMarkerItIsNotProduction(UnitTester $I) : void
    {
        $I->assertFalse((new Bootstrap(__DIR__ . '/no-such-marker'))->isProduction());
    }

    public function theProductionImageAndTheMakefileUseTheSameMarker(UnitTester $I) : void
    {
        $root = dirname(__DIR__, 2);

        $I->assertStringContainsString('RUN touch ' . Bootstrap::PRODUCTION_MARKER, (string) file_get_contents($root . '/.docker/web/prod.Dockerfile'));
        $I->assertStringContainsString('-f ' . Bootstrap::PRODUCTION_MARKER, (string) file_get_contents($root . '/Makefile'));
    }
}
