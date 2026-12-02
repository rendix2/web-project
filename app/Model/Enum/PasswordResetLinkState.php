<?php declare(strict_types=1);

namespace App\Model\Enum;

/**
 * What a link from the "forgotten password" e-mail is worth (App\Model\Facade\PasswordResetFacade::inspect()).
 */
enum PasswordResetLinkState : string
{
    case Valid = 'valid';
    case Unknown = 'unknown';
    case Expired = 'expired';
}
