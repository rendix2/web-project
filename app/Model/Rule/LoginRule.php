<?php declare(strict_types=1);

namespace App\Model\Rule;

use App\Model\Enum\LoginVerdict;

/**
 * The order of the decisions of a sign in, without a database, a request or a hasher: the limits first (the address, then the user name),
 * then whether the account exists, whether the password is right and ONLY THEN whether the account is active (so "not active" is said
 * only to someone who knows the password). What is expensive - the count of the attempts of the user name, the hash comparison - is a
 * callable that the rule asks only when the decision gets there.
 */
class LoginRule
{
    /**
     * The first step, before the account is looked up: `null` when no limit blocks the sign in.
     *
     * @param callable(): bool $usernameBlocked
     */
    public function blockedBy(bool $ipBlocked, callable $usernameBlocked) : ?LoginVerdict
    {
        if ($ipBlocked) {
            return LoginVerdict::IpBlocked;
        }

        if ($usernameBlocked()) {
            return LoginVerdict::UsernameBlocked;
        }

        return null;
    }

    /**
     * The second step: `$storedHash` is `null` for an unknown user name.
     *
     * @param callable(string): bool $passwordMatches gets the stored hash
     */
    public function verdict(?string $storedHash, bool $isActive, callable $passwordMatches) : LoginVerdict
    {
        if ($storedHash === null) {
            return LoginVerdict::UnknownUser;
        }

        if (!$passwordMatches($storedHash)) {
            return LoginVerdict::WrongPassword;
        }

        if (!$isActive) {
            return LoginVerdict::NotActive;
        }

        return LoginVerdict::Allowed;
    }
}
