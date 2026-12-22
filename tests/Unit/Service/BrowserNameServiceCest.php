<?php declare(strict_types=1);

namespace Tests\Unit\Service;

use App\Service\BrowserNameService;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Nette\Http\Request;
use Nette\Http\UrlScript;
use Tests\Support\UnitTester;

/**
 * BrowserNameService: the name of the browser from the User-Agent; a request without one has none (the parser throws on an empty header).
 */
class BrowserNameServiceCest
{
    /**
     * @param Example<int, string|null> $example
     */
    #[DataProvider('agents')]
    public function itNamesTheBrowser(UnitTester $I, Example $example) : void
    {
        $userAgent = $example[0];
        assert(is_string($userAgent));

        $service = new BrowserNameService(new Request(new UrlScript('http://localhost/'), headers: ['User-Agent' => $userAgent]));

        $I->assertSame($example[1], $service->current());
    }

    public function aRequestWithoutUserAgentHasNoBrowser(UnitTester $I) : void
    {
        $service = new BrowserNameService(new Request(new UrlScript('http://localhost/')));

        $I->assertNull($service->current());
    }

    public function anEmptyUserAgentHasNoBrowserAndDoesNotThrow(UnitTester $I) : void
    {
        $service = new BrowserNameService(new Request(new UrlScript('http://localhost/'), headers: ['User-Agent' => '']));

        $I->assertNull($service->current());
    }

    /**
     * @return array<string, array{0: string, 1: string|null}>
     */
    protected function agents() : array
    {
        return [
            'Firefox' => ['Mozilla/5.0 (X11; Linux x86_64; rv:121.0) Gecko/20100101 Firefox/121.0', 'Firefox'],
            'Chrome' => [
                'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                'Chrome',
            ],
            'Edge' => [
                'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36 Edg/120.0.0.0',
                'Edge',
            ],
        ];
    }
}
