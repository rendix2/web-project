<?php declare(strict_types=1);

namespace App\Model\Enum;

/**
 * What the start of a request does about the "stay logged in" cookie (`Model\Rule\AutoLoginRule`).
 */
enum AutoLoginStep
{
    /** nothing: an error page (a forward) or a visitor that is signed in */
    case Skip;

    /** the session was refused (a deactivated account, a changed password): forget it and the cookie of this device */
    case ForgetSession;

    /** a visitor that is not signed in: the cookie, when there is one, signs them in */
    case TryCookie;
}
