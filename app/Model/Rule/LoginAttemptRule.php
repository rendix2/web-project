<?php declare(strict_types=1);

namespace App\Model\Rule;

use DateTimeImmutable;
use Nette\Utils\Strings;

/**
 * The limit of the failed sign ins (per IP address and per user name): 5 attempts within 900 seconds, the user name counted under one key
 * whatever its case. No collaborators, the instant and the count come in.
 */
class LoginAttemptRule
{
    private const int MAX_ATTEMPTS = 5;

    private const int WINDOW_SECONDS = 900;

    /** the length of the column `username` (the same as the user name of an account) */
    private const int KEY_LENGTH = 512;

    /**
     * The oldest instant that still counts.
     */
    public function windowStart(DateTimeImmutable $now) : DateTimeImmutable
    {
        return $now->modify('-' . self::WINDOW_SECONDS . ' seconds');
    }

    /**
     * The fifth attempt within the window blocks the sixth.
     */
    public function isBlocked(int $attemptsInWindow) : bool
    {
        return $attemptsInWindow >= self::MAX_ATTEMPTS;
    }

    /**
     * `Admin` and `admin` are one account, so one counter (a different case must not avoid the limit). A longer text than the column is cut:
     * the attempt is stored and counted, not a 500 of the sign in.
     */
    public function usernameKey(string $username) : string
    {
        return Strings::substring(Strings::lower($username), 0, self::KEY_LENGTH);
    }
}
