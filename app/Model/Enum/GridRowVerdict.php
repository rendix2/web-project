<?php declare(strict_types=1);

namespace App\Model\Enum;

/**
 * What a signal of a grid may do with the row it names (GridRowAccessRule).
 */
enum GridRowVerdict
{
    case Allowed;
    case NotFound;
    case Forbidden;
}
