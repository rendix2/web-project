<?php declare(strict_types=1);

namespace App\Model\Enum;

/**
 * What a permission is about (Core/AccessAuthorizator says which role may).
 */
enum AccessResource : string
{
    case Users = 'users';
    case Roles = 'roles';
}
