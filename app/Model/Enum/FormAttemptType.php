<?php declare(strict_types=1);

namespace App\Model\Enum;

/**
 * The public forms whose use is limited per IP address (and per e-mail), App\Service\FormAttemptService.
 */
enum FormAttemptType : string
{
    case Registration = 'registration';
    case ActivationResend = 'activation_resend';
    /** the current password asked again of a signed in user (a stolen session must not guess it) */
    case CurrentPassword = 'current_password';
    /** a request to change the e-mail sends a mail to any address the signed in user types */
    case EmailChange = 'email_change';

    /**
     * How many attempts are allowed within windowSeconds().
     */
    public function maxAttempts() : int
    {
        return match ($this) {
            self::Registration => 5,
            self::ActivationResend => 3,
            self::CurrentPassword, self::EmailChange => 5,
        };
    }

    public function windowSeconds() : int
    {
        return match ($this) {
            self::Registration, self::EmailChange => 3600,
            self::ActivationResend, self::CurrentPassword => 900,
        };
    }
}
