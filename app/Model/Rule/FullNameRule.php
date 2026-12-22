<?php declare(strict_types=1);

namespace App\Model\Rule;

use Nette\Utils\Strings;

/**
 * The "name surname" of the quick edit of a list is split at the FIRST run of white space: the first word is the name, the rest is the
 * surname (so "Jan van der Berg" has the surname "van der Berg"). White space of every kind around the text is dropped. One word is not a full name.
 */
class FullNameRule
{
    /**
     * @return array{name: string, surname: string}|null `null` = not a name and a surname
     */
    public function split(string $fullName) : ?array
    {
        if (!mb_check_encoding($fullName, 'UTF-8')) {
            return null;
        }

        // trim() leaves a no-break space and the other white space of Unicode: it would be a name of nothing and a surname.
        // Strings::trim() takes its second argument as LETTERS, not as a pattern (`\s` would cut the letter s), so the pattern is a replace
        $clean = Strings::replace($fullName, '~^\s+|\s+$~', '', utf8: true);

        $parts = Strings::split($clean, '~\s+~', limit: 2, utf8: true);

        // the sides were cleaned, so two parts are two non-empty words
        if (count($parts) !== 2) {
            return null;
        }

        return [
            'name' => $parts[0],
            'surname' => $parts[1],
        ];
    }
}
