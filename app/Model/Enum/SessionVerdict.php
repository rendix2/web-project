<?php declare(strict_types=1);

namespace App\Model\Enum;

/**
 * What an existing session comes to at the next request (`Model\Rule\SessionRule`). Every verdict but `Valid` signs the visitor out;
 * what else follows is for the service that asks (deleting the tokens, the notice on the login page).
 */
enum SessionVerdict
{
    /** the account is gone */
    case UserGone;

    /** an administrator switched the account off: its "stay logged in" tokens go too */
    case Deactivated;

    /** the password was changed elsewhere: the login page says why */
    case PasswordChanged;

    /** the user signed this device out in the list of the devices */
    /** the user ended their other sessions */
    case SignedOutEverywhere;
    case DeviceSignedOut;

    case Valid;
}
