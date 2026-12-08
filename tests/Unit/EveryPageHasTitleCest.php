<?php declare(strict_types=1);

namespace Tests\Unit;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\Support\UnitTester;

/**
 * Regression (2026-12-08): no page of the public user part had a title, the tab of the browser showed the address.
 */
class EveryPageHasTitleCest
{
    public function everyPageDefinesItsTitle(UnitTester $I) : void
    {
        $pages = 0;
        $missing = [];
        $ui = dirname(__DIR__, 2) . '/app/UI';

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($ui, FilesystemIterator::SKIP_DOTS)) as $file) {
            assert($file instanceof SplFileInfo);

            if ($file->getFilename() !== 'default.latte') {
                continue;
            }

            $pages++;

            if (preg_match('~\{block title\}\s*\S.*?\{/block\}~s', (string) file_get_contents($file->getPathname())) !== 1) {
                $missing[] = str_replace($ui . '/', '', $file->getPathname());
            }
        }

        $I->assertGreaterThan(15, $pages);
        $I->assertSame([], $missing, 'A page needs {block title}: ' . implode(', ', $missing));
    }
}
