<?php declare(strict_types=1);

namespace App\Model\Enum;

/**
 * What a request to a presenter comes to (`Model\Rule\PresenterAccessRule`): it goes on, the visitor is sent to the login (with the
 * reason), or the signed in user is refused.
 */
enum AccessVerdict
{
    /** the presenter needs nothing more, or the visitor has what it needs */
    case Pass;

    /** the session ended because the password changed: the login page says so */
    case PasswordChanged;

    /** the presenter needs a signed in user: the login, then back to the page */
    case LoginRequired;

    /** signed in, but without a permission the presenter asks for: 403 */
    case Forbidden;
}
