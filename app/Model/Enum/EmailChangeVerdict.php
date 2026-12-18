<?php declare(strict_types=1);

namespace App\Model\Enum;

/**
 * What the link that confirms a new e-mail address comes to (`Model\Rule\EmailChangeRule`).
 */
enum EmailChangeVerdict
{
    case Unknown;
    case Expired;
    case Taken;
    case Confirmed;

    /**
     * The reason of `EmailChangeException` (a suffix of the translation key), `null` when the change goes through. An unknown and an expired
     * link are told the same: the visitor does not learn which of the two it was.
     */
    public function reason() : ?string
    {
        return match ($this) {
            self::Unknown, self::Expired => 'invalid',
            self::Taken => 'taken',
            self::Confirmed => null,
        };
    }
}
