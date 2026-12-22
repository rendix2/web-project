<?php declare(strict_types=1);

namespace App\UI\Web\User\ForgetPassword\Change;

/**
 * class ChangePasswordValue
 *
 * @package App\UI\Web\User\ForgetPassword\Change
 */
final class ChangePasswordValues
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
