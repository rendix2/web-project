<?php declare(strict_types=1);

namespace App\Model\Enum;

/**
 * What the sign in with a user name and a password comes to (`Model\Rule\LoginRule`). An unknown user name and a wrong password are two
 * verdicts with ONE message: the visitor must not learn which accounts exist.
 */
enum LoginVerdict
{
    case IpBlocked;
    case UsernameBlocked;
    case UnknownUser;
    case WrongPassword;
    case NotActive;
    case Allowed;

    /**
     * The translation key the sign in answers with, `null` when it lets the user in.
     */
    public function errorKey() : ?string
    {
        return match ($this) {
            self::IpBlocked => 'web-user-login.error.ipBlocked',
            self::UsernameBlocked => 'web-user-login.error.userBlocked',
            self::UnknownUser, self::WrongPassword => 'web-user-login.error.invalidCredentials',
            self::NotActive => 'web-user-login.error.userNotActive',
            self::Allowed => null,
        };
    }

    /**
     * Whether the attempt is written down (and counts to the limits): a wrong guess does, a refusal by the limit and a right password of an
     * inactive account do not.
     */
    public function isFailedAttempt() : bool
    {
        return match ($this) {
            self::UnknownUser, self::WrongPassword => true,
            self::IpBlocked, self::UsernameBlocked, self::NotActive, self::Allowed => false,
        };
    }
}
