<?php declare(strict_types=1);

namespace App\Model\Rule;

use App\Model\Enum\SessionVerdict;

/**
 * Whether an existing session may go on, decided at every request. The ORDER is the rule: the account first, then whether it is active, whether
 * the password is still the one the session signed in with, whether the
 * user ended their other sessions since, and only then the device (a query, so a callable asked only when the earlier
 * questions let the session through).
 */
class SessionRule
{
    /**
     * @param int|null $deviceId the "stay logged in" record this session belongs to, `null` for a session without one
     * @param callable(int): bool $deviceExists whether that record still exists for the user
     */
    public function decide(
        bool $userExists,
        bool $isActive,
        bool $identityIsCurrent,
        bool $sessionKeyIsCurrent,
        ?int $deviceId,
        callable $deviceExists,
    ) : SessionVerdict
    {
        if (!$userExists) {
            return SessionVerdict::UserGone;
        }

        if (!$isActive) {
            return SessionVerdict::Deactivated;
        }

        if (!$identityIsCurrent) {
            return SessionVerdict::PasswordChanged;
        }

        if (!$sessionKeyIsCurrent) {
            return SessionVerdict::SignedOutEverywhere;
        }

        if ($deviceId !== null && !$deviceExists($deviceId)) {
            return SessionVerdict::DeviceSignedOut;
        }

        return SessionVerdict::Valid;
    }
}
