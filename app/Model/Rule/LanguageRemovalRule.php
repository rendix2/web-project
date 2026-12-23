<?php declare(strict_types=1);

namespace App\Model\Rule;

use App\Model\Enum\LanguageRemovalProblem;

/**
 * A language can be deleted unless it is the default one or somebody uses it. No collaborators: the facts come in as arguments.
 */
class LanguageRemovalRule
{
    /**
     * @param callable(): int $users asked only for a language that is not the default one (it is a query)
     */
    public function problemOf(bool $isDefault, callable $users) : ?LanguageRemovalProblem
    {
        if ($isDefault) {
            return LanguageRemovalProblem::IsDefault;
        }

        if ($users() > 0) {
            return LanguageRemovalProblem::HasUsers;
        }

        return null;
    }
}
