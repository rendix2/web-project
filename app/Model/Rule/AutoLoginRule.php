<?php declare(strict_types=1);

namespace App\Model\Rule;

use App\Model\Enum\AutoLoginStep;

/**
 * The decisions about "stay logged in" that need no session and no cookie: what the start of a request does, and whether a password change
 * keeps the device that made it signed in. What is read from the session comes in as a callable, asked in this order and only when needed.
 */
class AutoLoginRule
{
    /**
     * @param callable(): bool $signedIn whether the visitor is signed in (the identity is checked again first)
     * @param callable(): bool $sessionRefused whether the session had a user that the identity handler refused
     */
    public function step(bool $isForward, callable $signedIn, callable $sessionRefused) : AutoLoginStep
    {
        if ($isForward || $signedIn()) {
            return AutoLoginStep::Skip;
        }

        if ($sessionRefused()) {
            return AutoLoginStep::ForgetSession;
        }

        return AutoLoginStep::TryCookie;
    }

    /**
     * After a password change: only the device of the user that changed THEIR OWN password stays signed in, every other session ends.
     * An administrator changing the password of somebody else keeps nobody but themselves, and a visitor that is not signed in nobody.
     */
    public function staysSignedIn(bool $signedIn, int|string|null $signedInId, int $changedUserId) : bool
    {
        return $signedIn && $signedInId === $changedUserId;
    }

    /**
     * The "stay logged in" record of the device is renewed after a password change only for the account it belongs to: the cookie of
     * one user must not remember the device for another (an administrator changing their own password under a foreign cookie).
     */
    public function isRecordOfTheChangedUser(int $recordUserId, int $changedUserId) : bool
    {
        return $recordUserId === $changedUserId;
    }
}
