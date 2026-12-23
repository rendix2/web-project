<?php declare(strict_types=1);

namespace App\Model\Rule;

use App\Model\Enum\GridRowVerdict;

/**
 * Whether a signal of a grid may act on the row it names. The order matters:
 * 1. a malformed id is a row that cannot be found, and the database is not asked about it (PostgreSQL would answer by an error),
 * 2. a row the grid's own query does not show does not exist for this user (one answer for a missing and a foreign one),
 * 3. without a condition everybody who reaches the page may do it,
 * 4. otherwise the row is loaded and the condition must say exactly `true`: the row is seen, only the action is not allowed.
 */
class GridRowAccessRule
{
    /**
     * @param callable(): bool $rowIsVisible whether the grid's own query has the row
     * @param (callable(object): mixed)|null $condition the row condition of the action, `null` when it has none
     * @param callable(): ?object $findRow the row the condition is asked about
     */
    public function verdict(bool $idIsValid, callable $rowIsVisible, ?callable $condition, callable $findRow) : GridRowVerdict
    {
        if (!$idIsValid) {
            return GridRowVerdict::NotFound;
        }

        if (!$rowIsVisible()) {
            return GridRowVerdict::NotFound;
        }

        if ($condition === null) {
            return GridRowVerdict::Allowed;
        }

        $row = $findRow();

        if ($row === null) {
            return GridRowVerdict::NotFound;
        }

        return $condition($row) === true ? GridRowVerdict::Allowed : GridRowVerdict::Forbidden;
    }
}
