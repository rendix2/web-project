<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Enum\LinkState;
use App\Model\Rule\LinkStateRule;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Tests\Support\UnitTester;

/**
 * LinkStateRule: unknown, expired or valid from two facts - and a link that does not exist is unknown whatever the time says.
 */
class LinkStateRuleCest
{
    /**
     * @param Example<int, bool|string> $example
     */
    #[DataProvider('facts')]
    public function theTwoFactsGiveTheState(UnitTester $I, Example $example) : void
    {
        $found = $example[0];
        $expired = $example[1];
        assert(is_bool($found) && is_bool($expired));

        $state = new LinkStateRule()->stateOf($found, $expired);

        $I->assertSame($example[2], $state->name, 'found ' . var_export($found, true) . ', expired ' . var_export($expired, true));
    }

    /**
     * @return array<string, array{0: bool, 1: bool, 2: string}>
     */
    protected function facts() : array
    {
        return [
            'not found, not expired' => [false, false, LinkState::Unknown->name],
            'not found, "expired"' => [false, true, LinkState::Unknown->name],
            'found, expired' => [true, true, LinkState::Expired->name],
            'found, fresh' => [true, false, LinkState::Valid->name],
        ];
    }
}
