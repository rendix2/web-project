<?php declare(strict_types=1);

namespace App\Model\Rule;

use App\Model\Enum\CurrentPasswordResult;

/**
 * Whether the current password a signed in user typed is accepted. The limit comes FIRST: while it blocks, not even the right password is
 * accepted (and the hash is not compared at all), otherwise an attacker could tell the right one by the answer.
 */
class CurrentPasswordRule
{
    /**
     * @param callable(): bool $matches whether the typed password is the current one (a hash comparison, asked only when nothing blocks)
     */
    public function decide(bool $blocked, callable $matches) : CurrentPasswordResult
    {
        if ($blocked) {
            return CurrentPasswordResult::Blocked;
        }

        if ($matches()) {
            return CurrentPasswordResult::Correct;
        }

        return CurrentPasswordResult::Wrong;
    }
}
