<?php declare(strict_types=1);

namespace App\Model\Enum;

/**
 * What a secret link or token is worth (`Model\Rule\LinkStateRule`): the link of the forgotten password e-mail, the "stay logged in" token.
 */
enum LinkState
{
    /** no such link (never made, used up, or of another account): nothing is said about which */
    case Unknown;

    /** it was valid once, it is not any more */
    case Expired;

    case Valid;
}
