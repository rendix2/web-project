<?php declare(strict_types=1);

namespace Tests\Support\DI;

use Nette\DI\Definitions\ServiceDefinition;
use Nette\Http\IRequest;
use Nette\Http\IResponse;
use Tests\Support\Http\Request;
use Tests\Support\Http\Response;

/**
 * Points the test container's httpRequest at Tests\Support\Http\Request instead of
 * Contributte\Codeception\Http\Request, which is missing isFrom(), and httpResponse at Tests\Support\Http\Response, which
 * remembers the cookies.
 */
class HttpExtension extends \Contributte\Codeception\DI\HttpExtension
{
    public function beforeCompile() : void
    {
        parent::beforeCompile();

        $builder = $this->getContainerBuilder();
        $request = $builder->getByType(IRequest::class) ?? 'httpRequest';

        if ($builder->hasDefinition($request)) {
            $definition = $builder->getDefinition($request);

            if ($definition instanceof ServiceDefinition) {
                $definition->setFactory(Request::class);
            }
        }

        $response = $builder->getByType(IResponse::class) ?? 'httpResponse';

        if ($builder->hasDefinition($response)) {
            $definition = $builder->getDefinition($response);

            if ($definition instanceof ServiceDefinition) {
                $definition->setFactory(Response::class);
            }
        }
    }
}
