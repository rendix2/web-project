<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Service\BrowserNameService;
use Nette\Http\Request;
use Nette\Http\UrlScript;
use Tests\Support\MutationTester;

/**
 * The browser name of the current request: none without a User-Agent (the parser throws on an empty one), the name of the browser with one.
 *
 * Target: app/Service/BrowserNameService.php
 * Missed because: the tests sent either no header or a real one in a single place; the empty header and the real name were never both asserted
 * Found: 2026-12-18 by `make infection`
 */
class BrowserNameServiceCest
{
    private const string CHROME = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';

    private const string FIREFOX = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:121.0) Gecko/20100101 Firefox/121.0';

    public function aRealUserAgentGivesTheBrowserName(MutationTester $I) : void
    {
        $I->assertSame('Chrome', $this->service(self::CHROME)->current());
        $I->assertSame('Firefox', $this->service(self::FIREFOX)->current());
    }

    public function noOrEmptyUserAgentGivesNothing(MutationTester $I) : void
    {
        $I->assertNull($this->service(null)->current());
        $I->assertNull($this->service('')->current());
    }

    private function service(?string $userAgent) : BrowserNameService
    {
        $headers = $userAgent === null ? [] : ['User-Agent' => $userAgent];

        return new BrowserNameService(new Request(new UrlScript('http://localhost/', '/'), headers: $headers));
    }
}
