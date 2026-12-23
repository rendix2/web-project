<?php declare(strict_types=1);

namespace App\Model\Rule;

/**
 * The number of a record from the address of a page (`?userId=...` of the links sent by e-mail): a whole positive number that fits the
 * column (BIGINT), or null. Anything else (`abc`, `1.5`, `-1`, a number beyond the range) can be no record; asked from the database it
 * is an error of PostgreSQL ("invalid input syntax for type bigint", "out of range") and a 500 instead of a refusal
 * (Regression/Link/MalformedUserIdIsNotFoundCest). Leading zeros (`007`) are refused too, because `filter_var()` does not take them: an id has
 * one spelling, so the same record has not several addresses.
 */
class RecordIdRule
{
    public function parse(string $text) : ?int
    {
        if (!ctype_digit($text)) {
            return null;
        }

        $id = filter_var($text, FILTER_VALIDATE_INT);

        return is_int($id) && $id > 0 ? $id : null;
    }
}
