<?php declare(strict_types=1);

namespace App\UI\Grid;

use Doctrine\DBAL\Types\Types;
use Ramsey\Uuid\Doctrine\UuidType;
use Ramsey\Uuid\Uuid;

/**
 * Whether the id of a request can be a value of a primary key of the given DBAL type: SecuredDatagrid answers 404 for one that
 * cannot, before it reaches Doctrine / PostgreSQL.
 */
final readonly class RowIdValidator
{
    /**
     * Ranges of the integer primary keys (DBAL type name => [min, max]).
     */
    private const array INTEGER_RANGES = [
        Types::SMALLINT => [-32768, 32767],
        Types::INTEGER => [-2147483648, 2147483647],
        Types::BIGINT => [PHP_INT_MIN, PHP_INT_MAX],
    ];

    public function isValid(?string $type, string $id) : bool
    {
        if ($type === UuidType::NAME) {
            return Uuid::isValid($id);
        }

        if ($type === null || !isset(self::INTEGER_RANGES[$type])) {
            return true; // a string key etc.: any value is a valid query parameter
        }

        [$min, $max] = self::INTEGER_RANGES[$type];

        // digits only (an optional minus, no leading zeros, no "+", no spaces) and within the range: "abc", "", "1.5" and a number
        // beyond PHP_INT_MAX (cast to PHP_INT_MAX) do not survive the round trip
        return (string) (int) $id === $id && (int) $id >= $min && (int) $id <= $max;
    }
}
