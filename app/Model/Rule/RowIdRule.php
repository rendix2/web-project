<?php declare(strict_types=1);

namespace App\Model\Rule;

use App\Model\Enum\RowIdType;
use Ramsey\Uuid\Uuid;

/**
 * Whether the id of a request can be a value of a primary key of the given DBAL type: SecuredDatagrid answers 404 for one that
 * cannot, before it reaches Doctrine / PostgreSQL. A type that is not in `RowIdType` (a string key, `null`) accepts any text.
 *
 * It is not shared with `RecordIdRule` on purpose (decided with the manager 2026-12-23): that one is a POSITIVE id of a link, this one
 * a signed value of a typed range, and the only common part is one expression; a third user of "a canonical whole number" is the time
 * to make it one rule.
 */
final readonly class RowIdRule
{
    public function isValid(?string $type, string $id) : bool
    {
        $rowIdType = $type === null ? null : RowIdType::tryFrom($type);

        if ($rowIdType === null) {
            return true; // a string key etc.: any value is a valid query parameter
        }

        return match ($rowIdType) {
            RowIdType::Uuid => Uuid::isValid($id),
            RowIdType::Smallint => $this->isWholeNumberBetween($id, -32768, 32767),
            RowIdType::Integer => $this->isWholeNumberBetween($id, -2147483648, 2147483647),
            // a canonical whole number of PHP is a 64-bit integer, which is the range of BIGINT: nothing to compare
            RowIdType::Bigint => $this->isCanonicalWholeNumber($id),
        };
    }

    /**
     * Digits only (an optional minus, no leading zeros, no "+", no spaces, no "-0"): "abc", "", "1.5" and a number beyond PHP_INT_MAX
     * (cast to PHP_INT_MAX) do not survive the round trip.
     */
    private function isCanonicalWholeNumber(string $id) : bool
    {
        return (string) (int) $id === $id;
    }

    private function isWholeNumberBetween(string $id, int $min, int $max) : bool
    {
        return $this->isCanonicalWholeNumber($id) && (int) $id >= $min && (int) $id <= $max;
    }
}
