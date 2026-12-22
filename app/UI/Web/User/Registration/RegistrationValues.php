<?php declare(strict_types=1);

namespace App\UI\Web\User\Registration;

/**
 * class RegistrationValues
 *
 * @package App\UI\Web\User\Registration
 */
final class RegistrationValues
{
    public string $name;

    public string $surname;

    public string $username;

    public string $email;

    public string $password;

    /** the honeypot: empty for a person */
    public string $homepage;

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
