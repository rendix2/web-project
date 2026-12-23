<?php declare(strict_types=1);

namespace Tests\Unit;

use App\Bootstrap;
use Tests\Support\UnitTester;

/**
 * Production = the marker file of the production image, nothing else (no Host header, no IP). Debug (Tracy) is OFF unless NETTE_DEBUG asks
 * for it (the development containers), as in the skeletons of Contributte; the marker forbids it even when the variable is set by mistake.
 * (From alfred, where a detection by the host showed Tracy in production.)
 */
class ProductionDetectionCest
{
    public function theImageWithTheMarkerIsProduction(UnitTester $I) : void
    {
        $I->assertTrue(new Bootstrap(__FILE__)->isProduction());
    }

    public function withoutTheMarkerItIsNotProduction(UnitTester $I) : void
    {
        $I->assertFalse(new Bootstrap(__DIR__ . '/no-such-marker')->isProduction());
    }

    public function theProductionImageAndTheMakefileUseTheSameMarker(UnitTester $I) : void
    {
        $root = dirname(__DIR__, 2);

        $I->assertStringContainsString('RUN touch ' . Bootstrap::PRODUCTION_MARKER, (string) file_get_contents($root . '/.docker/web/prod.Dockerfile'));
        $I->assertStringContainsString('-f ' . Bootstrap::PRODUCTION_MARKER, (string) file_get_contents($root . '/Makefile'));
    }

    public function debugIsOffByDefaultAndOnlyTheVariableTurnsItOn(UnitTester $I) : void
    {
        $previous = getenv('NETTE_DEBUG');

        try {
            putenv('NETTE_DEBUG');
            $I->assertFalse(new Bootstrap(__DIR__ . '/no-such-marker')->boot('console')->isDebugMode(), 'Off without the variable.');

            putenv('NETTE_DEBUG=1');
            $I->assertTrue(new Bootstrap(__DIR__ . '/no-such-marker')->boot('console')->isDebugMode(), 'On with the variable.');
            $I->assertFalse(new Bootstrap(__FILE__)->boot('console')->isDebugMode(), 'Never in the production image, even with the variable.');
        } finally {
            putenv($previous === false ? 'NETTE_DEBUG' : 'NETTE_DEBUG=' . $previous);
        }
    }
}
