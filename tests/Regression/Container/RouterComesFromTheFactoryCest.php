<?php declare(strict_types=1);

namespace Tests\Regression\Container;

use App\Core\LocaleRouter;
use App\Core\RouterFactory;
use Nette\Http\Request;
use Nette\Http\UrlScript;
use Nette\Routing\Router;
use Tests\Support\RegressionTester;

/**
 * The router of the container is built by the service RouterFactory.
 *
 * Symptom: with `routing: cache: true` the container did not compile: "Call to undefined method RoutingExtension::getService()".
 * Cause: the routing cache evaluates the body of the router service at compile time, which works only for a static factory call.
 * Fix: the router is a normal service (`router: @routerFactory::create()`), `routing: cache: false`.
 * Found: 2026-11-18 (the date of the first commit of the test)
 * Fails without the fix: the router would not be the LocaleRouter decorating the RouterFactory result; not re-run against the old code.
 */
class RouterComesFromTheFactoryCest
{
    public function theRouterOfTheContainerComesFromTheRouterFactory(RegressionTester $I) : void
    {
        $router = $I->grabService(Router::class);

        $I->assertInstanceOf(LocaleRouter::class, $router);
        $I->assertInstanceOf(RouterFactory::class, $I->grabService(RouterFactory::class));
    }

    public function theRouterOfTheContainerMatchesTheRoutesOfTheApplication(RegressionTester $I) : void
    {
        $router = $I->grabService(Router::class);
        $request = new Request(new UrlScript('http://example.com/admin.user.edit/default/12', '/'));

        $I->assertSame(
            [
                'presenter' => 'Admin:User:Edit',
                'action' => 'default',
                'id' => '12',
            ],
            $router->match($request),
        );
    }
}
