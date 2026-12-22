<?php declare(strict_types=1);

namespace App\Model\Rule;

use App\Model\Enum\EmailChangeVerdict;
use Nette\Utils\Strings;

/**
 * The decisions about changing the e-mail of an account that need no database: the one writing of an address, whether an address is the
 * same one, whether a text can be the secret of a link, and what a confirmation link comes to. Whether another account owns the address is
 * a query, so it comes in as a callable that is asked only when the link is known and has not expired.
 */
class EmailChangeRule
{
    private const string TOKEN_PATTERN = '~^[0-9a-f]{64}$~D';

    /**
     * The address as it is kept: trimmed and lower case (UTF-8).
     */
    public function normalize(string $email) : string
    {
        return Strings::lower(trim($email));
    }

    /**
     * Whether two addresses are the same mailbox for an account: a different case is the same address (spaces are not trimmed here, the
     * forms do it).
     */
    public function isSameAddress(string $first, string $second) : bool
    {
        return Strings::lower($first) === Strings::lower($second);
    }

    /**
     * Whether a text has the shape of the secret of a link (64 lower case hexadecimal characters, the SHA-256 of the token's length): anything
     * else is not even looked up.
     */
    public function tokenHasTheRightShape(#[\SensitiveParameter] string $token) : bool
    {
        return Strings::match($token, self::TOKEN_PATTERN) !== null;
    }

    /**
     * @param callable(): bool $takenByAnother whether the new address belongs to another account now
     */
    public function verdict(bool $requestFound, bool $expired, callable $takenByAnother) : EmailChangeVerdict
    {
        if (!$requestFound) {
            return EmailChangeVerdict::Unknown;
        }

        if ($expired) {
            return EmailChangeVerdict::Expired;
        }

        if ($takenByAnother()) {
            return EmailChangeVerdict::Taken;
        }

        return EmailChangeVerdict::Confirmed;
    }
}
