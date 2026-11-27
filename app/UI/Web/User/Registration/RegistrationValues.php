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
}
