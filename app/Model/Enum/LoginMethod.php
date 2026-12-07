<?php declare(strict_types=1);

namespace App\Model\Enum;

enum LoginMethod : string
{
    case Password = 'password';
    /** the "stay logged in" cookie */
    case RememberMe = 'rememberMe';
}
