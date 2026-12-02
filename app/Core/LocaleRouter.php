<?php declare(strict_types=1);

namespace App\Core;

use Nette\Http\IRequest;
use Nette\Http\UrlScript;
use Nette\Routing\Router;

/**
 * Keeps `?locale=en` in every URL the application builds while the visitor reads a page in that language (contributte/translation
 * reads it from the router). A decorator of the route list instead of a persistent parameter of a base presenter.
 */
final class LocaleRouter implements Router
{
    public function __construct(
        private readonly Router   $router,
        private readonly IRequest $httpRequest,
    )
    {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function match(IRequest $httpRequest) : ?array
    {
        return $this->router->match($httpRequest);
    }

    /**
     * @param array<string, mixed> $params
     */
    public function constructUrl(array $params, UrlScript $refUrl) : ?string
    {
        $locale = $this->httpRequest->getQuery('locale');

        if (!array_key_exists('locale', $params) && is_string($locale)) {
            $params['locale'] = $locale;
        }

        return $this->router->constructUrl($params, $refUrl);
    }
}
