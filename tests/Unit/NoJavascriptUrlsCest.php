<?php declare(strict_types=1);

namespace Tests\Unit;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\Support\UnitTester;

/**
 * Regression (2026-12-07): "back" of the profile edit was `javascript:history.back()`, which the Content-Security-Policy blocks,
 * so the link did nothing. A link has a real address.
 */
class NoJavascriptUrlsCest
{
    public function noTemplateLinksToJavascript(UnitTester $I) : void
    {
        $found = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/app', FilesystemIterator::SKIP_DOTS));
        $templates = 0;

        foreach ($files as $file) {
            assert($file instanceof SplFileInfo);

            if ($file->getExtension() !== 'latte') {
                continue;
            }

            $templates++;

            if (preg_match('~=\s*["\']\s*javascript:~i', (string) file_get_contents($file->getPathname())) === 1) {
                $found[] = $file->getPathname();
            }
        }

        $I->assertGreaterThan(20, $templates);
        $I->assertSame([], $found, implode("\n", $found));
    }
}
