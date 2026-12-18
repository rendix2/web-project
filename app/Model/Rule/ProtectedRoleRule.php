<?php declare(strict_types=1);

namespace App\Model\Rule;

use App\Model\Enum\BuiltInRole;

/**
 * Which role is kept as it is: without the role Admin nobody is an administrator, so it can be neither deleted nor renamed. The database says the
 * same (trigger `protect_admin_role`), this class is the one place the application asks; a page hides the button by it and a facade refuses by it.
 */
class ProtectedRoleRule
{
    public function isProtected(string $roleName) : bool
    {
        return $roleName === BuiltInRole::Admin->value;
    }

    /**
     * A protected role may "be saved" under its own name (nothing changes), under no other.
     */
    public function mayRename(string $currentName, string $newName) : bool
    {
        return !$this->isProtected($currentName) || $newName === $currentName;
    }
}
