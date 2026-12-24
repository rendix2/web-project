<?php declare(strict_types=1);

namespace App\Model\Rule;

/**
 * Who may have a new activation link: an account that still waits for its activation. An active one has nothing to activate, and one
 * without a waiting activation was deactivated by an administrator - it must not be able to activate itself again.
 */
class ResendActivationRule
{
    /**
     * The activation that gets the new key, null when nothing is to be sent.
     *
     * @template T of object
     * @param callable(): ?T $waitingActivation asked ONLY for an account that is not active (it is a query)
     * @return ?T
     */
    public function activationToRenew(bool $isActive, callable $waitingActivation) : ?object
    {
        if ($isActive) {
            return null;
        }

        return $waitingActivation();
    }
}
