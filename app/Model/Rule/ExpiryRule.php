<?php declare(strict_types=1);

namespace App\Model\Rule;

use DateTimeInterface;

/**
 * When a link, a token or a request stops being valid: a thing is valid up to AND including the instant it expires, a microsecond later it is
 * expired. A rule without collaborators (the instants come in), so it is tested without a container or a database; the one place that
 * says it - the activation, the reset and the e-mail change links and the "stay logged in" token all ask here.
 */
class ExpiryRule
{
    public function isExpired(DateTimeInterface $validUntil, DateTimeInterface $now) : bool
    {
        return $validUntil < $now;
    }
}
