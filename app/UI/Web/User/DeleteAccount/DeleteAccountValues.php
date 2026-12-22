<?php declare(strict_types=1);

namespace App\UI\Web\User\DeleteAccount;

final class DeleteAccountValues
{
    public string $currentPassword;

    public bool $confirm;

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
