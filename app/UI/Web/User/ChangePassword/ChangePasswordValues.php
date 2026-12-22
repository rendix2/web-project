<?php declare(strict_types=1);

namespace App\UI\Web\User\ChangePassword;

/**
 * class ChangePasswordValues
 *
 * @package App\UI\Web\User\ChangePassword
 */
final class ChangePasswordValues
{
    public string $currentPassword;

    public string $password;

    public string $password2;

    /**
     * @return array<mixed> the values for a dump, the secrets hidden
     */
    public function __debugInfo() : array
    {
        $values = get_object_vars($this);
        $values['currentPassword'] = '***';
        $values['password'] = '***';
        $values['password2'] = '***';

        return $values;
    }
}
