<?php declare(strict_types=1);

namespace App\Model\Enum;

/**
 * How renaming or deleting a role ended. Nothing was changed unless it is `Done`.
 */
enum AdminRoleResult
{
    case Done;

    /** the role may not be renamed or deleted (`Model\Rule\ProtectedRoleRule`) */
    case Protected;
}
