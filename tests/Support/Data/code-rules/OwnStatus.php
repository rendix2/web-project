<?php declare(strict_types=1);

namespace Tests\Support\Data\CodeRules;

enum OwnStatus : string
{
    case Open = 'open';
    case Closed = 'closed';
}
