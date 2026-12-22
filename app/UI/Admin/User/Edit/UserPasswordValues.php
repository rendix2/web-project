<?php declare(strict_types=1);

namespace App\UI\Admin\User\Edit;

final class UserPasswordValues
{
    public string $password;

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
