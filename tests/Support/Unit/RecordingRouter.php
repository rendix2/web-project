<?php declare(strict_types=1);

namespace Tests\Support\Unit;

use Nette\Http\IRequest;
use Nette\Http\UrlScript;
use Nette\Routing\Router;

/**
 * A router that remembers the parameters of every URL it was asked to build (a Unit test of a router decorator).
 */
class RecordingRouter implements Router
{
    /** @var list<array<string, mixed>> */
    public array $built;

    public function __construct()
    {
        $this->built = [];
    }

    /**
     * @return array<string, mixed>
     */
    public function match(IRequest $httpRequest) : array
    {
        return ['presenter' => 'Matched'];
    }

    /**
     * @param array<string, mixed> $params
     */
    public function constructUrl(array $params, UrlScript $refUrl) : string
    {
        $this->built[] = $params;

        return 'http://localhost/built';
    }
}
