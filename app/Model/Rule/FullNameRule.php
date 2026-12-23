<?php declare(strict_types=1);

namespace App\Model\Rule;

use Nette\Utils\Strings;

/**
 * The "name surname" of the quick edit of a list is split at the FIRST run of white space: the first word is the name, the rest is the
 * surname (so "Jan van der Berg" has the surname "van der Berg"). White space of every kind around the text is dropped. One word is not a full name.
 *
 * The one field cannot say where a stored name ends ("Jan Maria" + "Novák" reads as "Jan Maria Novák"), so a text with the same words as the
 * stored name and surname keeps both as they are. What remains: a name of several words that is really CHANGED is split at the first white space
 * again ("Jan Maria Nováková" becomes "Jan" + "Maria Nováková"), and white space alone is not a change. Two fields are on the edit page.
 */
class FullNameRule
{
    /**
     * The name and surname after the text of a STORED account was submitted: the stored ones when its words did not change.
     *
     * @return array{name: string, surname: string}|null `null` = not a name and a surname
     */
    public function edited(string $fullName, string $name, string $surname) : ?array
    {
        if (mb_check_encoding($fullName, 'UTF-8') && $this->words($fullName) === $this->words($name . ' ' . $surname)) {
            return [
                'name' => $name,
                'surname' => $surname,
            ];
        }

        return $this->split($fullName);
    }

    /**
     * @return array{name: string, surname: string}|null `null` = not a name and a surname
     */
    public function split(string $fullName) : ?array
    {
        if (!mb_check_encoding($fullName, 'UTF-8')) {
            return null;
        }

        $parts = Strings::split($this->clean($fullName), '~\s+~', limit: 2, utf8: true);

        // the sides were cleaned, so two parts are two non-empty words
        if (count($parts) !== 2) {
            return null;
        }

        return [
            'name' => $parts[0],
            'surname' => $parts[1],
        ];
    }

    /**
     * @return list<string>
     */
    private function words(string $text) : array
    {
        return Strings::split($this->clean($text), '~\s+~', utf8: true);
    }

    private function clean(string $text) : string
    {
        // trim() leaves a no-break space and the other white space of Unicode: it would be a name of nothing and a surname.
        // Strings::trim() takes its second argument as LETTERS, not as a pattern (`\s` would cut the letter s), so the pattern is a replace
        return Strings::replace($text, '~^\s+|\s+$~', '', utf8: true);
    }
}
