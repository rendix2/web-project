<?php declare(strict_types=1);

namespace App\Model\Enum;

enum AutoLoginTokenVerdict
{
    /** the token of the cookie is the one of the record */
    case Current;

    /** the token replaced a moment ago: a request that was already on its way */
    case JustReplaced;

    /** an older token of the series: the cookie has been copied */
    case Stolen;
}
