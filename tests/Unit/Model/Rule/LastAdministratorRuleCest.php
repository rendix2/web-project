<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Rule\LastAdministratorRule;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Tests\Support\UnitTester;

/**
 * LastAdministratorRule: only an active user with the role Admin can be the last one, and the others are counted ONLY then.
 */
class LastAdministratorRuleCest
{
    /**
     * @param Example<int, list<string>|bool> $example
     */
    #[DataProvider('roles')]
    public function itFindsTheRoleAdminWhereverItIs(UnitTester $I, Example $example) : void
    {
        $given = $example[0];
        assert(is_array($given));
        $names = [];

        foreach ($given as $name) {
            assert(is_string($name));
            $names[] = $name;
        }

        $I->assertSame($example[1], new LastAdministratorRule()->isAdministrator($names), implode(',', $names));
    }

    public function itAcceptsAnyIterableOfRoles(UnitTester $I) : void
    {
        $rule = new LastAdministratorRule();
        $generator = (static function () : \Generator {
            yield 'Normal';
            yield 'Admin';
        })();

        $I->assertTrue($rule->isAdministrator($generator));
        $I->assertFalse($rule->isAdministrator(new \ArrayIterator(['Normal'])));
    }

    public function anActiveAdministratorWithoutOthersIsTheLast(UnitTester $I) : void
    {
        $I->assertTrue(new LastAdministratorRule()->isLast(true, true, static fn () : int => 0));
    }

    public function anActiveAdministratorWithAnotherOneIsNotTheLast(UnitTester $I) : void
    {
        $rule = new LastAdministratorRule();

        $I->assertFalse($rule->isLast(true, true, static fn () : int => 1));
        $I->assertFalse($rule->isLast(true, true, static fn () : int => 7));
    }

    public function nobodyElseIsAskedAboutWhoCannotBeTheLast(UnitTester $I) : void
    {
        $rule = new LastAdministratorRule();
        $asked = new \ArrayObject();
        $others = static function () use ($asked) : int {
            $asked->append(1);

            return 0;
        };

        // not an administrator, or not active: false, and the (expensive) count of the others is never fetched
        $I->assertFalse($rule->isLast(false, true, $others));
        $I->assertFalse($rule->isLast(true, false, $others));
        $I->assertFalse($rule->isLast(false, false, $others));
        $I->assertCount(0, $asked);
    }

    public function theCountIsFetchedOnceForPossibleLastAdministrator(UnitTester $I) : void
    {
        $calls = new \ArrayObject();
        $others = static function () use ($calls) : int {
            $calls->append(1);

            return 0;
        };

        $I->assertTrue(new LastAdministratorRule()->isLast(true, true, $others));
        $I->assertCount(1, $calls);
    }

    /**
     * @return array<string, array{0: list<string>, 1: bool}>
     */
    protected function roles() : array
    {
        return [
            'none' => [[], false],
            'only normal' => [['Normal'], false],
            'only admin' => [['Admin'], true],
            'admin first' => [['Admin', 'Normal'], true],
            'admin last' => [['Normal', 'Editor', 'Admin'], true],
            'a lower case admin is another role' => [['admin'], false],
            'a role that only contains admin' => [['Administrator', 'SuperAdmin'], false],
        ];
    }
}
