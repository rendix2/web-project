<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Rule\OwnAccountRule;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Tests\Support\UnitTester;

/**
 * OwnAccountRule: an account is "own" only for the same id; a visitor (`null`) owns none.
 */
class OwnAccountRuleCest
{
    /**
     * @param Example<int, int|bool|null> $example
     */
    #[DataProvider('pairs')]
    public function onlyTheSameIdIsTheOwnAccount(UnitTester $I, Example $example) : void
    {
        $userId = $example[0];
        $signedIn = $example[1];
        assert(is_int($userId) && ($signedIn === null || is_int($signedIn)));

        $I->assertSame($example[2], new OwnAccountRule()->isOwnAccount($userId, $signedIn), $userId . ' / ' . ($signedIn ?? 'null'));
    }

    /**
     * @return array<string, array{0: int, 1: int|null, 2: bool}>
     */
    protected function pairs() : array
    {
        return [
            'the same' => [5, 5, true],
            'another' => [1, 2, false],
            'another, the other way' => [2, 1, false],
            'a visitor' => [5, null, false],
            'zero is not null' => [0, null, false],
            'zero is zero' => [0, 0, true],
        ];
    }
}
