<?php declare(strict_types=1);

namespace App\UI\Admin\User\List;

/**
 * The datagrid adds its own controls (`_id`, submit buttons) to the same container -> dynamic properties.
 *
 * class UserInlineEditValues
 *
 * @package App\UI\Admin\User\List
 */
#[\AllowDynamicProperties]
final class UserInlineEditValues
{
    public string $name;

    public string $surname;

    public string $username;

    public int $isActive;
}
