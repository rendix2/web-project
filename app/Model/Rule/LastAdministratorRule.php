<?php declare(strict_types=1);

namespace App\Model\Rule;

use App\Model\Enum\BuiltInRole;

/**
 * Who is "the last administrator": an ACTIVE user who has the role Admin, while no other active user has it. The data (the roles, the flag,
 * the count of the others) come in, so the rule is tested without a database; the service that asks it only fetches them.
 */
class LastAdministratorRule
{
    /**
     * @param iterable<string> $roleNames the names of the roles of the user
     */
    public function isAdministrator(iterable $roleNames) : bool
    {
        foreach ($roleNames as $name) {
            if ($name === BuiltInRole::Admin->value) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param callable(): int $otherActiveAdministrators asked ONLY when the user could be the last one (it is a query)
     */
    public function isLast(bool $isAdministrator, bool $isActive, callable $otherActiveAdministrators) : bool
    {
        if (!$isAdministrator || !$isActive) {
            return false;
        }

        return $otherActiveAdministrators() === 0;
    }
}
