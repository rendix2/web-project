<?php declare(strict_types=1);

namespace App\UI\Admin\User\Create;

/**
 * class CreateUserValues
 *
 * @package App\UI\Admin\User\Create
 */
final class CreateUserValues
{
    public string $name;

    public string $surname;

    public string $username;

    public string $email;

    public string $password;

    public bool $isActive;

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
