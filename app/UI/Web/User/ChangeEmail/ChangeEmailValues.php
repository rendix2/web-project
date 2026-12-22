<?php declare(strict_types=1);

namespace App\UI\Web\User\ChangeEmail;

/**
 * class ChangeEmailValues
 *
 * @package App\UI\Web\User\ChangeEmail
 */
final class ChangeEmailValues
{
    public string $currentPassword;

    public string $email;

    /**
     * @return array<mixed> the values for a dump, the secrets hidden
     */
    public function __debugInfo() : array
    {
        $values = get_object_vars($this);
        $values['currentPassword'] = '***';

        return $values;
    }
}
