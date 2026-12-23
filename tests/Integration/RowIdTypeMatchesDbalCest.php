<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Enum\RowIdType;
use Doctrine\DBAL\Types\Types;
use Ramsey\Uuid\Doctrine\UuidType;
use Tests\Support\IntegrationTester;

/**
 * `RowIdType` of the model must not depend on DBAL, so its values are literals: they are the names of the DBAL types.
 */
class RowIdTypeMatchesDbalCest
{
    public function theValuesAreTheNamesOfTheDbalTypes(IntegrationTester $I) : void
    {
        $I->assertSame(Types::SMALLINT, RowIdType::Smallint->value);
        $I->assertSame(Types::INTEGER, RowIdType::Integer->value);
        $I->assertSame(Types::BIGINT, RowIdType::Bigint->value);
        $I->assertSame(UuidType::NAME, RowIdType::Uuid->value);
    }
}
