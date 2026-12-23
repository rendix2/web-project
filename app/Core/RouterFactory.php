<?php declare(strict_types=1);

namespace App\Core;

use Nette\Application\Routers\Route;
use Nette\Application\Routers\RouteList;
use Nette\Http\IRequest;
use Nette\Routing\Router;

/**
 * A normal service (config/services.neon `routerFactory`), the router service is `@routerFactory::create()`.
 */
final readonly class RouterFactory
{
    /**
     * The locales of the application = `translation: locales: whitelist` of config/ext/translation.neon (`RouterFactoryCest` compares them).
     * contributte/translation compares only the FIRST TWO characters of `?locale=` with its whitelist and takes the whole string (`csx`,
     * `cs/`), so the address is checked here: the filter of the route (`Route::FilterIn` of nette/application, nothing of our own) matches no
     * route for another value, and the page is a 404.
     */
    public const array LOCALES = ['cs', 'en', 'sk'];

    public function __construct(
        private IRequest $httpRequest,
    )
    {
    }

    public function create() : Router
    {
        $router = new RouteList();
        $locale = [
            Route::FilterIn => static fn (mixed $value) : ?string => is_string($value) && in_array($value, self::LOCALES, true) ? $value : null,
        ];

        $router->addRoute(
            '<presenter>/<action>/<uuid>',
            [
                'locale' => $locale,
                'uuid' => [
                    Route::Pattern => '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}',
                ],
            ],
        );

        $router->addRoute(
            '<presenter>/<action>/<id>',
            [
                'locale' => $locale,
                'id' => [
                    Route::Pattern => '\d+',
                ],
            ],
        );

        $router->addRoute(
            '<presenter>/<action>',
            [
                'presenter' => 'Web:Home',
                'action' => 'default',
                'locale' => $locale,
            ],
        );

        return new LocaleRouter($router, $this->httpRequest);
    }
}
