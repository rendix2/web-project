<?php declare(strict_types=1);

namespace App\Model\Rule;

use App\Model\Enum\LinkState;

/**
 * The state of a link or token from two facts the caller looked up: whether a record for it exists, and (for an existing one) whether it has
 * expired (`ExpiryRule`). An unknown link is never reported as an expired one, and the other way round: the answer for a link that does not
 * exist does not depend on a time at all.
 */
class LinkStateRule
{
    public function stateOf(bool $found, bool $expired) : LinkState
    {
        if (!$found) {
            return LinkState::Unknown;
        }

        if ($expired) {
            return LinkState::Expired;
        }

        return LinkState::Valid;
    }
}
