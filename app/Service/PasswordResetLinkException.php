<?php declare(strict_types=1);

namespace App\Service;

use App\Model\Enum\LinkState;
use RuntimeException;

/**
 * The link of the forgotten password e-mail is not valid: `LinkState::Unknown` (never made, used up, of another account, a malformed id)
 * or `LinkState::Expired`. It is an exception on purpose (decided by the user 2026-12-23): a returned verdict can be ignored and the
 * password would be changed for a link that is worth nothing; an exception cannot be overlooked.
 *
 * Looked up in Nette (utils, security, application: no pattern of a one-time link with an expiry) and Contributte (none) 2026-12-23.
 */
final class PasswordResetLinkException extends RuntimeException
{
    public function __construct(
        public readonly LinkState $state,
    )
    {
        parent::__construct('The link of the forgotten password is not valid: ' . $state->name);
    }
}
