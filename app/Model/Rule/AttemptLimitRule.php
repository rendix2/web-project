<?php declare(strict_types=1);

namespace App\Model\Rule;

use App\Model\Enum\FormAttemptType;
use DateTimeImmutable;
use Nette\Utils\Strings;

/**
 * The limit of the attempts of a public form: how far back the counting goes, when the count blocks, and the one writing of an e-mail the
 * attempts are kept under (trimmed, lower case as UTF-8: `Á` and `á` are one address). No collaborators, the instant comes in.
 */
class AttemptLimitRule
{
    /**
     * The oldest instant that still counts.
     */
    public function windowStart(FormAttemptType $type, DateTimeImmutable $now) : DateTimeImmutable
    {
        return $now->modify('-' . $type->windowSeconds() . ' seconds');
    }

    /**
     * Whether so many attempts within the window block the form: the LAST allowed attempt is the one that blocks the next.
     */
    public function isBlocked(FormAttemptType $type, int $attemptsInWindow) : bool
    {
        return $attemptsInWindow >= $type->maxAttempts();
    }

    public function emailKey(string $email) : string
    {
        return Strings::lower(trim($email));
    }
}
