<?php declare(strict_types=1);

namespace Tests\Unit;

use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use Nette\Utils\Strings;
use Tests\Support\UnitTester;

/**
 * The Content-Security-Policy (`script-src 'self' 'nonce-...'`) runs no inline script and no `on*="..."` attribute: JavaScript lives in
 * `assets/`, a template passes its data in `data-*` attributes. A template with an inline script would work in the browser until the
 * header is on, and then break silently. It happened (2026-12-07): "back" of the profile edit was `javascript:history.back()`, so the
 * link did nothing; a link has a real address.
 *
 * From family-tree. Differs only in the scripts: this project has them in `assets/` only (no `www/js`), and only `app.js` there.
 */
class NoInlineJavascriptCest
{
    public function noTemplateHasAnInlineScriptOrAnEventAttribute(UnitTester $I) : void
    {
        $found = [];
        $templates = 0;

        foreach (Finder::findFiles('*.latte', '*.phtml')->from(dirname(__DIR__, 2) . '/app') as $file) {
            $templates++;
            $source = FileSystem::read($file->getPathname());

            foreach (Strings::matchAll($source, '#<script\b(?![^>]*\ssrc=)[^>]*>#i') as $tag) {
                $found[] = $file->getFilename() . ': inline ' . $tag[0];
            }

            foreach (Strings::matchAll($source, '#\s(on[a-z]+)\s*=\s*["\']#i') as $attribute) {
                $found[] = $file->getFilename() . ': ' . $attribute[1] . '=""';
            }

            foreach (Strings::matchAll($source, '#=\s*["\']\s*javascript:#i') as $url) {
                $found[] = $file->getFilename() . ': javascript: url';
            }
        }

        $I->assertGreaterThan(20, $templates);
        $I->assertSame([], $found, implode("\n", $found));
    }

    /**
     * The policy has no `unsafe-eval`: a string run as code throws, and in main.js everything after it never runs.
     */
    public function noOwnScriptRunsTextAsCode(UnitTester $I) : void
    {
        $found = [];
        $scripts = 0;

        foreach (Finder::findFiles('*.js')->from(dirname(__DIR__, 2) . '/assets') as $file) {
            $scripts++;

            if (Strings::match(FileSystem::read($file->getPathname()), '#\beval\s*\)?\s*\(|\bnew\s+Function\b#') !== null) {
                $found[] = $file->getFilename();
            }
        }

        $I->assertGreaterThan(0, $scripts);
        $I->assertSame([], $found, implode("\n", $found));
    }

    public function theGuardCatchesEachKindOfInlineJavascript(UnitTester $I) : void
    {
        $html = '<script>a()</script><script defer src="/a.js"></script><script nonce="x">b()</script>';
        $inline = Strings::matchAll($html, '#<script\b(?![^>]*\ssrc=)[^>]*>#i');

        $I->assertCount(2, $inline);
        $attribute = Strings::match('<a onclick="x()">', '#\s(on[a-z]+)\s*=\s*["\']#i');

        $I->assertNotNull($attribute);
        $I->assertSame('onclick', $attribute[1]);
        $I->assertNull(Strings::match('<a data-confirm="x" class="ont">', '#\s(on[a-z]+)\s*=\s*["\']#i'));
        $I->assertNotNull(Strings::match('<a href="javascript:history.back()">', '#=\s*["\']\s*javascript:#i'));
    }
}
