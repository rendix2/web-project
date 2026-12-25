<?php declare(strict_types=1);

namespace App\Model\Rule;

use App\Model\Enum\AutoLoginTokenVerdict;
use DateTimeImmutable;

/**
 * "Stay logged in": how long a record lives and what a token of its series is worth.
 */
class AutoLoginTokenRule
{
    private const int IDLE_DAYS = 30;

    private const int MAX_DAYS = 90;

    private const int GRACE_SECONDS = 30;

    /**
     * 30 days from the last use, never more than 90 days from the sign in.
     */
    public function validUntil(DateTimeImmutable $createdAt, DateTimeImmutable $now) : DateTimeImmutable
    {
        return min($now->modify('+' . self::IDLE_DAYS . ' days'), $createdAt->modify('+' . self::MAX_DAYS . ' days'));
    }

    public function verdict(bool $isCurrent, bool $isPrevious, ?DateTimeImmutable $rotatedAt, DateTimeImmutable $now) : AutoLoginTokenVerdict
    {
        if ($isCurrent) {
            return AutoLoginTokenVerdict::Current;
        }

        if ($isPrevious && $rotatedAt !== null && $now <= $rotatedAt->modify('+' . self::GRACE_SECONDS . ' seconds')) {
            return AutoLoginTokenVerdict::JustReplaced;
        }

        return AutoLoginTokenVerdict::Stolen;
    }
}
