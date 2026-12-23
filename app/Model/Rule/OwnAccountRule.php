<?php declare(strict_types=1);

namespace App\Model\Rule;

/**
 * Whether an account is the signed in user's own: only the owner sees the private data of a profile, and nobody deletes himself from
 * the list of the administration. A visitor (`null`) owns no account.
 */
class OwnAccountRule
{
    /**
     * Strict on purpose: `0 == null` is true in PHP, a loose comparison would make the account with id 0 the visitor's own.
     */
    public function isOwnAccount(int $userId, ?int $signedInUserId) : bool
    {
        return $userId === $signedInUserId;
    }
}
