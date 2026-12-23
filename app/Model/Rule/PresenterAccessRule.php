<?php declare(strict_types=1);

namespace App\Model\Rule;

use App\Model\Enum\AccessVerdict;

/**
 * Whether a request to a presenter may go on, decided by `#[RequiresLogin]` / `#[RequiresPermission]`: the ORDER is the rule. A forward (the
 * error page) is never guarded; a session that ended by a password change says so before anything else; a presenter that asks for a
 * permission asks for a login too; the first permission the user lacks refuses. What costs something (taking the notice out of the session,
 * asking the authorizator) comes in as a callable and is asked only when the verdict still depends on it.
 */
class PresenterAccessRule
{
    /**
     * @param callable(): bool $passwordChangedNotice whether the session ended by a password change (taking the notice out of the session)
     * @param list<string> $resources the permissions the presenter asks for
     * @param callable(): bool $signedIn whether a user is signed in; asked only for a presenter that needs a login (asking starts the session)
     * @param callable(string): bool $isAllowed whether the signed in user has the permission
     */
    public function verdict(
        bool $isForward,
        callable $passwordChangedNotice,
        bool $requiresLogin,
        array $resources,
        callable $signedIn,
        callable $isAllowed,
    ) : AccessVerdict
    {
        if ($isForward) {
            return AccessVerdict::Pass;
        }

        if ($passwordChangedNotice()) {
            return AccessVerdict::PasswordChanged;
        }

        if (!$requiresLogin && $resources === []) {
            return AccessVerdict::Pass;
        }

        if (!$signedIn()) {
            return AccessVerdict::LoginRequired;
        }

        foreach ($resources as $resource) {
            if (!$isAllowed($resource)) {
                return AccessVerdict::Forbidden;
            }
        }

        return AccessVerdict::Pass;
    }
}
