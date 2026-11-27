<?php declare(strict_types=1);

namespace App\Model\Enum;

/**
 * The public forms whose use is limited per IP address (and per e-mail), App\Service\FormAttemptService.
 */
enum FormAttemptType : string
{
    case Registration = 'registration';
    case ActivationResend = 'activation_resend';

    /**
     * How many attempts are allowed within windowSeconds().
     */
    public function maxAttempts() : int
    {
        return match ($this) {
            self::Registration => 5,
            self::ActivationResend => 3,
        };
    }

    public function windowSeconds() : int
    {
        return match ($this) {
            self::Registration => 3600,
            self::ActivationResend => 900,
        };
    }
}
