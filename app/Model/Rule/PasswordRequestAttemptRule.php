<?php declare(strict_types=1);

namespace App\Model\Rule;

use DateTimeImmutable;
use Nette\Utils\Strings;

/**
 * The limit of the requests for a new password (per IP address and per e-mail): 5 requests within 900 seconds. A limit of its own, not the
 * one of the sign in: it protects a mailbox from being flooded with links, the other one the passwords from being guessed - two risks that
 * may get two numbers.
 */
class PasswordRequestAttemptRule
{
    private const int MAX_ATTEMPTS = 5;

    private const int WINDOW_SECONDS = 900;

    /**
     * The oldest instant that still counts.
     */
    public function windowStart(DateTimeImmutable $now) : DateTimeImmutable
    {
        return $now->modify('-' . self::WINDOW_SECONDS . ' seconds');
    }

    public function isBlocked(int $attemptsInWindow) : bool
    {
        return $attemptsInWindow >= self::MAX_ATTEMPTS;
    }

    public function emailKey(string $email) : string
    {
        return Strings::lower($email);
    }
}
