<?php declare(strict_types=1);

namespace Tests\Unit;

use App\UI\Grid\RowIdValidator;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Tests\Support\UnitTester;

/**
 * The limits of every integer type from both sides, the shapes of a number that are none, uuid and the other types.
 */
class RowIdValidatorCest
{
    /**
     * @param Example<int, mixed> $example
     */
    #[DataProvider('ids')]
    public function theIdFitsTheTypeOrNot(UnitTester $I, Example $example) : void
    {
        $type = $example[0];
        $id = $example[1];
        assert(($type === null || is_string($type)) && is_string($id));

        $I->assertSame($example[2], new RowIdValidator()->isValid($type, $id));
    }

    /**
     * @return list<array{string|null, string, bool}>
     */
    protected function ids() : array
    {
        $valid = [
            ['smallint', ['-32768', '0', '32767']],
            ['integer', ['-2147483648', '1', '2147483647']],
            ['bigint', ['-9223372036854775808', '2147483648', '9223372036854775807']],
            ['uuid', ['f9662a2c-84a5-4fec-bf54-014bf6359a86']],
            ['string', ['', 'abc', '1.5']],
            [null, ['', 'abc']],
        ];

        $invalid = [
            ['smallint', ['-32769', '32768']],
            ['integer', ['-2147483649', '2147483648', '', 'abc', '1a', '1.5', '01', '+1', ' 1', '1 ']],
            ['bigint', ['-9223372036854775809', '9223372036854775808']],
            ['uuid', ['', '1', 'f9662a2c-84a5-4fec-bf54', 'f9662a2c-84a5-4fec-bf54-014bf6359a86x']],
        ];

        $examples = [];

        $expectations = [[$valid, true], [$invalid, false]];

        foreach ($expectations as [$groups, $expected]) {
            foreach ($groups as [$type, $ids]) {
                foreach ($ids as $id) {
                    $examples[] = [$type, $id, $expected];
                }
            }
        }

        return $examples;
    }
}
