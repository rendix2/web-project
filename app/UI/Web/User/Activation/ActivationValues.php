<?php declare(strict_types=1);

namespace App\UI\Web\User\Activation;

final class ActivationValues
{
    public string $password;

    /**
     * @return array<string, string> the values for a dump, the secret hidden
     */
    public function __debugInfo() : array
    {
        return ['password' => '***'];
    }
}
