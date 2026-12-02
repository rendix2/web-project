<?php declare(strict_types=1);

namespace App\Model\Enum;

/**
 * The roles the application itself knows (the fixtures create them). An administrator can add more rows to the table of roles,
 * those have no permission until Core/AccessAuthorizator gives them one.
 */
enum BuiltInRole : string
{
    case Normal = 'Normal';
    case Admin = 'Admin';
}
