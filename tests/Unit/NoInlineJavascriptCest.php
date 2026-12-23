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
    private const string INLINE_SCRIPT = '#<script\b(?![^>]*\ssrc=)[^>]*>#i';

    private const string EVENT_ATTRIBUTE = '#\s(on[a-z]+)\s*=\s*["\']#i';

    private const string JAVASCRIPT_URL = '#=\s*["\']\s*javascript:#i';

    private const string TEXT_AS_CODE = '#\beval\s*\)?\s*\(|\bnew\s+Function\b#';

    public function noTemplateHasAnInlineScriptOrAnEventAttribute(UnitTester $I) : void
    {
        $found = [];
        $templates = 0;

        foreach (Finder::findFiles('*.latte', '*.phtml')->from(dirname(__DIR__, 2) . '/app') as $file) {
            $templates++;
            $source = FileSystem::read($file->getPathname());

            foreach (Strings::matchAll($source, self::INLINE_SCRIPT) as $tag) {
                $found[] = $file->getFilename() . ': inline ' . $tag[0];
            }

            foreach (Strings::matchAll($source, self::EVENT_ATTRIBUTE) as $attribute) {
                $found[] = $file->getFilename() . ': ' . $attribute[1] . '=""';
            }

            foreach (Strings::matchAll($source, self::JAVASCRIPT_URL) as $url) {
                $found[] = $file->getFilename() . ': javascript: url';
            }
        }

        $I->assertGreaterThan(20, $templates);
        $I->assertSame([], $found, implode("\n", $found));
    }

    /**
     * The policy has no `unsafe-eval`: a string run as code throws, and in app.js everything after it never runs.
     */
    public function noOwnScriptRunsTextAsCode(UnitTester $I) : void
    {
        $found = [];
        $scripts = 0;

        foreach (Finder::findFiles('*.js')->from(dirname(__DIR__, 2) . '/assets') as $file) {
            $scripts++;

            if (Strings::match(FileSystem::read($file->getPathname()), self::TEXT_AS_CODE) !== null) {
                $found[] = $file->getFilename();
            }
        }

        $I->assertGreaterThan(0, $scripts);
        $I->assertSame([], $found, implode("\n", $found));
    }

    public function theGuardCatchesEachKindOfInlineJavascript(UnitTester $I) : void
    {
        $html = '<script>a()</script><script defer src="/a.js"></script><script nonce="x">b()</script>';

        $I->assertCount(2, Strings::matchAll($html, self::INLINE_SCRIPT));

        $attribute = Strings::match('<a onclick="x()">', self::EVENT_ATTRIBUTE);
        $I->assertNotNull($attribute);
        $I->assertSame('onclick', $attribute[1]);
        $I->assertNull(Strings::match('<a data-confirm="x" class="ont">', self::EVENT_ATTRIBUTE));

        $I->assertNotNull(Strings::match('<a href="javascript:history.back()">', self::JAVASCRIPT_URL));
        $I->assertNull(Strings::match('<a href="/javascript-guide">', self::JAVASCRIPT_URL));

        $code = ['eval(x)', 'window.eval (x)', '(0, eval)(x)', 'new Function("return 1")'];

        foreach ($code as $line) {
            $I->assertNotNull(Strings::match($line, self::TEXT_AS_CODE), $line);
        }

        $harmless = ['evaluate(x)', 'medieval(x)', 'newFunction(x)', 'function () {}'];

        foreach ($harmless as $line) {
            $I->assertNull(Strings::match($line, self::TEXT_AS_CODE), $line);
        }
    }
}
