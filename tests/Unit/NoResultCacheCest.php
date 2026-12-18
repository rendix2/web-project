<?php declare(strict_types=1);

namespace Tests\Unit;

use Nette\Utils\Finder;
use Tests\Support\UnitTester;

/**
 * Nothing in app/ asks Doctrine for a cached RESULT of a query (decided by the user 2026-12-18): a result that is kept goes stale, and the
 * queries of this application decide about limits, roles, sessions and e-mail addresses. The result cache is also a null adapter in
 * config/ext/nettrine.neon (`Integration/DoctrineResultCacheIsOffCest`), so even a forgotten call would keep nothing.
 */
class NoResultCacheCest
{
    private const array FORBIDDEN = [
        'enableResultCache',
        'useResultCache',
        'setResultCache',
        'setCacheable',
        'expireResultCache',
        'ResultCacheImpl',
        '#[Cache(',
        '#[Cache]',
    ];

    public function noCodeAsksForCachedResults(UnitTester $I) : void
    {
        $found = [];
        $files = Finder::findFiles('*.php')->from(__DIR__ . '/../../app');
        $forbidden = self::FORBIDDEN;

        foreach ($files as $file) {
            $source = (string) file_get_contents($file->getPathname());

            foreach ($forbidden as $needle) {
                if (str_contains($source, $needle)) {
                    $found[] = $file->getPathname() . ': ' . $needle;
                }
            }
        }

        $I->assertSame([], $found);
    }

    public function theSelfTestRecognisesTheCalls(UnitTester $I) : void
    {
        $source = '$query->enableResultCache(60);';

        $hits = array_filter(self::FORBIDDEN, static fn (string $needle) : bool => str_contains($source, $needle));

        $I->assertSame(['enableResultCache'], array_values($hits));
    }

    public function theConfigurationSaysNoResultCache(UnitTester $I) : void
    {
        $neon = (string) file_get_contents(__DIR__ . '/../../config/ext/nettrine.neon');

        $I->assertStringContainsString('resultCache: Symfony\Component\Cache\Adapter\NullAdapter()', $neon);
    }
}
