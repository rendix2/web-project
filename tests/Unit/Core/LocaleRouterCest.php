<?php declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\LocaleRouter;
use Nette\Http\IRequest;
use Nette\Http\Request;
use Nette\Http\UrlScript;
use Tests\Support\Unit\RecordingRouter;
use Tests\Support\UnitTester;

/**
 * LocaleRouter: `?locale=` of the page is kept in every URL the application builds, but never overrides a locale a link asks for.
 */
class LocaleRouterCest
{
    public function theLocaleOfThePageIsAddedToBuiltUrls(UnitTester $I) : void
    {
        $inner = $this->recordingRouter();
        $router = new LocaleRouter($inner, $this->request(['locale' => 'en']));

        $router->constructUrl(['presenter' => 'Web:Home'], new UrlScript('http://localhost/'));

        $I->assertSame(
            [
                [
                    'presenter' => 'Web:Home',
                    'locale' => 'en',
                ]],
            $inner->built,
        );
    }

    public function aLocaleOfTheLinkWins(UnitTester $I) : void
    {
        $inner = $this->recordingRouter();
        $router = new LocaleRouter($inner, $this->request(['locale' => 'en']));

        $router->constructUrl(
            [
                'presenter' => 'Web:Home',
                'locale' => 'sk',
            ],
            new UrlScript('http://localhost/'),
        );

        $I->assertSame(
            [
                [
                    'presenter' => 'Web:Home',
                    'locale' => 'sk',
                ]],
            $inner->built,
        );
    }

    public function aNullLocaleOfTheLinkIsAlsoRespected(UnitTester $I) : void
    {
        $inner = $this->recordingRouter();
        $router = new LocaleRouter($inner, $this->request(['locale' => 'en']));

        $router->constructUrl(['locale' => null], new UrlScript('http://localhost/'));

        $I->assertSame([['locale' => null]], $inner->built);
    }

    public function withoutLocaleInTheQueryNothingIsAdded(UnitTester $I) : void
    {
        $inner = $this->recordingRouter();
        $router = new LocaleRouter($inner, $this->request([]));

        $router->constructUrl(['presenter' => 'Web:Home'], new UrlScript('http://localhost/'));

        $I->assertSame([['presenter' => 'Web:Home']], $inner->built);
    }

    public function aLocaleThatIsNotTextIsIgnored(UnitTester $I) : void
    {
        $inner = $this->recordingRouter();
        $router = new LocaleRouter($inner, $this->request(['locale' => ['en']]));

        $router->constructUrl(['presenter' => 'Web:Home'], new UrlScript('http://localhost/'));

        $I->assertSame([['presenter' => 'Web:Home']], $inner->built);
    }

    public function theUrlAndTheMatchComeFromTheInnerRouter(UnitTester $I) : void
    {
        $inner = $this->recordingRouter();
        $request = $this->request([]);
        $router = new LocaleRouter($inner, $request);

        $I->assertSame('http://localhost/built', $router->constructUrl([], new UrlScript('http://localhost/')));
        $I->assertSame(['presenter' => 'Matched'], $router->match($request));
    }

    /**
     * @param array<string, mixed> $query
     */
    private function request(array $query) : IRequest
    {
        return new Request(new UrlScript('http://localhost/?' . http_build_query($query)));
    }

    private function recordingRouter() : RecordingRouter
    {
        return new RecordingRouter();
    }
}
