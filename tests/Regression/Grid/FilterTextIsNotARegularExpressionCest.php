<?php declare(strict_types=1);

namespace Tests\Regression\Grid;

use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Codeception\Util\Locator;
use Tests\Support\RegressionTester;

/**
 * The text of a filter of a grid is a text, not a regular expression.
 *
 * Symptom: a backslash or `${7*7}` in a filter of the administration made the page a 500 ("invalid regular expression", SQLSTATE 2201B).
 * Cause: the DQL function REGEXP passed the text to PostgreSQL as the pattern of `~*`, so what a person typed was a regular expression.
 * Fix: the function is CONTAINS_TEXT (`App\Database\Functions\ContainsText`): `strpos()` of the text in the column, ignoring case and accents.
 * Found: 2026-12-18 by the Security/Injection tests.
 * Fails without the fix: the filters below answered 500 with a backslash, an open bracket or a quantifier at the start; a dot or a
 * star matched everything.
 */
class FilterTextIsNotARegularExpressionCest
{
    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('texts')]
    public function textThatIsNotValidPatternIsJustText(RegressionTester $I, Example $example) : void
    {
        $text = $example[0];
        assert(is_string($text));
        $I->loginAsAdmin();

        $filtersByUrl = [
            '/admin.user.list/' => ['username', 'email', 'name', 'surname'],
            '/admin.role.list/' => ['name'],
        ];

        foreach ($filtersByUrl as $url => $filters) {
            foreach ($filters as $filter) {
                $I->amOnPage($url . '?' . http_build_query(['grid-filter' => [$filter => $text]]));
                $I->seeResponseCodeIs(200);
            }
        }
    }

    public function dotOrStarDoesNotMatchEverything(RegressionTester $I) : void
    {
        $label = 'regexfilter' . random_int(100000, 999999);
        $I->createUser($label);
        $I->loginAsAdmin();

        $texts = ['.*', '^' . $label . '$', $label . '|TestUsername'];

        foreach ($texts as $text) {
            $I->amOnPage('/admin.user.list/?' . http_build_query(['grid-filter' => ['username' => $text]]));
            $I->dontSee($label, Locator::firstElement('table > tbody'));
        }
    }

    public function theTextIsStillFoundWithoutCaseAndAccents(RegressionTester $I) : void
    {
        $label = 'Žluťák' . random_int(100000, 999999);
        $user = $I->createUser('regexaccent');
        $user->name = $label;
        $I->em()->flush();
        $I->loginAsAdmin();

        $I->amOnPage('/admin.user.list/?' . http_build_query(['grid-filter' => ['name' => strtolower('zlutak' . substr($label, -6))]]));

        $I->see($label, Locator::firstElement('table > tbody'));
    }

    /**
     * @return list<array{string}>
     */
    protected function texts() : array
    {
        return [['\\'], ['${7*7}'], ['*'], ['('], ['['], ['a{1'], ['+x'], ['?']];
    }
}
