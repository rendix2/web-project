<?php declare(strict_types=1);

namespace App\Model\Enum;

enum ActivationResult
{
    case Activated;
    /** no such user, a wrong or used key, an expired one */
    case InvalidLink;
    case WrongPassword;
    /** too many wrong passwords */
    case Blocked;
}
