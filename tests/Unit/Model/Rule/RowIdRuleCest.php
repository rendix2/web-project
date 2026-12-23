<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Rule\RowIdRule;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Tests\Support\UnitTester;

/**
 * The limits of every integer type from both sides, the shapes of a number that are none, uuid and the other types.
 */
class RowIdRuleCest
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

        $I->assertSame($example[2], new RowIdRule()->isValid($type, $id));
    }

    /**
     * @return list<array{string|null, string, bool}>
     */
    protected function ids() : array
    {
        $valid = [
            ['smallint', ['-32768', '-1', '0', '32767']],
            ['integer', ['-2147483648', '-1', '0', '1', '40000', '2147483647']],
            ['bigint', ['-9223372036854775808', '2147483648', '9223372036854775807']],
            // Uuid::isValid() is the logic of the library: these cases only confirm what it accepts (any case, the nil UUID)
            ['uuid', ['f9662a2c-84a5-4fec-bf54-014bf6359a86', 'F9662A2C-84A5-4FEC-BF54-014BF6359A86', '00000000-0000-0000-0000-000000000000']],
            ['string', ['', 'abc', '1.5']],
            ['text', ['', 'abc', '99999999999999999999']],
            [null, ['', 'abc']],
        ];

        $invalid = [
            // 40000 fits an integer, not a smallint: the ranges are not swapped
            ['smallint', ['-32769', '32768', '40000', '-0', '', 'abc']],
            ['integer', ['-2147483649', '2147483648', '', 'abc', '1a', '1.5', '01', '+1', ' 1', '1 ', '-0', '-00', '1e3', '--1']],
            ['bigint', ['-9223372036854775809', '9223372036854775808', '', 'abc', '1.5', '01', '-0', '+1', ' 1', '1 ', '1e3', '--1']],
            // without dashes the library says no
            ['uuid', ['', '1', 'f9662a2c84a54fecbf54014bf6359a86', 'f9662a2c-84a5-4fec-bf54', 'f9662a2c-84a5-4fec-bf54-014bf6359a86x']],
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
