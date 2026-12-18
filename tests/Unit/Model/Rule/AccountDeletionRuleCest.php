<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Rule\AccountDeletionRule;
use ArrayIterator;
use Tests\Support\UnitTester;

/**
 * AccountDeletionRule: under which keys the records without a foreign key are found when an account is deleted.
 */
class AccountDeletionRuleCest
{
    public function theCurrentAddressIsFirstAndEveryAddressOfTheHistoryFollows(UnitTester $I) : void
    {
        $keys = new AccountDeletionRule()->emailKeys('Jan@Example.com', ['old1@example.com', 'OLD2@example.com']);

        $I->assertSame(['jan@example.com', 'old1@example.com', 'old2@example.com'], $keys);
    }

    public function anAddressThatIsInTheHistoryToIsListedOnce(UnitTester $I) : void
    {
        $keys = new AccountDeletionRule()->emailKeys('a@example.com', ['A@Example.com', 'b@example.com', 'B@EXAMPLE.COM', 'a@example.com']);

        $I->assertSame(['a@example.com', 'b@example.com'], $keys);
    }

    public function anAccountWithoutHistoryHasItsCurrentAddress(UnitTester $I) : void
    {
        $I->assertSame(['only@example.com'], new AccountDeletionRule()->emailKeys('Only@Example.com', []));
    }

    public function accentedAddressesAreLowerCasedAsUtfEight(UnitTester $I) : void
    {
        $keys = new AccountDeletionRule()->emailKeys('ŠÁRKA@Example.com', ['ČEŠTÍN@EXAMPLE.COM']);

        $I->assertSame(['šárka@example.com', 'češtín@example.com'], $keys);
    }

    public function theHistoryMayBeAnyIterable(UnitTester $I) : void
    {
        $keys = new AccountDeletionRule()->emailKeys('a@example.com', new ArrayIterator(['b@example.com']));

        $I->assertSame(['a@example.com', 'b@example.com'], $keys);
    }

    public function theUserNameIsLowerCased(UnitTester $I) : void
    {
        $rule = new AccountDeletionRule();

        $I->assertSame('jan', $rule->usernameKey('JaN'));
        $I->assertSame('šárka', $rule->usernameKey('ŠÁRKA'));
        $I->assertSame('', $rule->usernameKey(''));
    }
}
