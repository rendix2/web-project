<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Rule\RecordIdRule;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Tests\Support\UnitTester;

/**
 * RecordIdRule: the number of a record from an address is a whole positive number that fits BIGINT, anything else is null.
 */
class RecordIdRuleCest
{
    /**
     * @param Example<int, string|int|null> $example
     */
    #[DataProvider('texts')]
    public function itParsesOnlyWholePositiveNumbersOfTheColumnRange(UnitTester $I, Example $example) : void
    {
        $text = $example[0];
        assert(is_string($text));

        $I->assertSame($example[1], new RecordIdRule()->parse($text), '"' . $text . '"');
    }

    /**
     * Whitespace and a sign are no digits, but `filter_var()` alone would accept them: the `ctype_digit()` in front of it is not redundant.
     *
     * @return array<string, array{0: string, 1: int|null}>
     */
    protected function texts() : array
    {
        return [
            'one' => ['1', 1],
            'a number' => ['42', 42],
            'the largest BIGINT' => ['9223372036854775807', PHP_INT_MAX],
            'beyond BIGINT' => ['9223372036854775808', null],
            'far beyond BIGINT' => ['99999999999999999999', null],
            'zero' => ['0', null],
            'zeros' => ['000', null],
            'a leading zero' => ['007', null],
            'one leading zero' => ['01', null],
            'negative' => ['-1', null],
            'a leading plus' => ['+1', null],
            'a leading space' => [' 1', null],
            'a trailing space' => ['1 ', null],
            'a decimal' => ['1.5', null],
            'a word' => ['abc', null],
            'empty' => ['', null],
        ];
    }
}
