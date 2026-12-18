<?php declare(strict_types=1);

namespace App\Model\Enum;

/**
 * How a request for a link of the forgotten password ended (`Model\Facade\PasswordResetRequestFacade`). The page says the same thing for an
 * unknown address, a blocked requester and a sent link (nothing may tell which accounts exist), so all of them are `Handled`.
 */
enum PasswordResetRequestResult
{
    /** nothing more to say: a link was sent, or there was no account, or the requester is blocked */
    case Handled;

    /** an account exists and the link could not be saved or sent: an operational error the page may say */
    case Failed;
}
