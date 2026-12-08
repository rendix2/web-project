<?php declare(strict_types=1);

namespace App\Core;

/**
 * Whether this is a development machine: Bootstrap turns the debug mode off only in the production image. A page shows the demo
 * accounts and the developer's help only when it is on.
 */
final readonly class DevelopmentMode
{
    public function __construct(public bool $enabled)
    {
    }
}
