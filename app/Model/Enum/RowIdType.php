<?php declare(strict_types=1);

namespace App\Model\Enum;

/**
 * The types of a primary key whose id a request may carry and that `RowIdRule` can check. The values are the names of the DBAL types
 * (`Types::SMALLINT`, `Types::INTEGER`, `Types::BIGINT`, `UuidType::NAME`): an enum of the model must not depend on DBAL, so
 * `Integration/RowIdTypeMatchesDbalCest` compares them.
 */
enum RowIdType : string
{
    case Smallint = 'smallint';
    case Integer = 'integer';
    case Bigint = 'bigint';
    case Uuid = 'uuid';
}
