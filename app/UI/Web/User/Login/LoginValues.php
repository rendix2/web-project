<?php declare(strict_types=1);

namespace App\UI\Web\User\Login;

/**
 * class LoginValues
 *
 * @package App\UI\Web\User\Login
 */
class LoginValues
{
    public string $username;

    public string $password;

    public bool $stayLoggedIn;

    /**
     * @return array<mixed> the values for a dump, the secrets hidden
     */
    public function __debugInfo() : array
    {
        $values = get_object_vars($this);
        $values['password'] = '***';

        return $values;
    }
}
