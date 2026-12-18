<?php declare(strict_types=1);

namespace Tests\Regression\Grid;

use Tests\Support\RegressionTester;

/**
 * A filter of a grid that arrives as an array is ignored.
 *
 * Symptom: `?grid-filter[username][]=x` on a list of the administration was a 500 (TypeError: explode(): Argument #2 must be of type
 * string, array given, in DoctrineDataSource).
 * Cause: the data source splits the text of a text filter by spaces and takes whatever the address holds; every filter of the grids is a
 * text or a select, an array can only be forged.
 * Fix: `UI/Grid/SecuredDatagrid::loadState()` drops array values of `filter`.
 * Found: 2026-12-18 by the Negative tests (PagesRefuseMalformedParametersCest).
 * Fails without the fix: the page answers with the TypeError (the test fails with it).
 */
class ArrayFilterValueIsIgnoredCest
{
    public function theListShowsTheRowsInsteadOfFailing(RegressionTester $I) : void
    {
        $user = $I->createUser('arrayfilter');
        $I->loginAsAdmin();

        $filters = [
            '/admin.user.list/' => 'username',
            '/admin.role.list/' => 'name',
            '/admin.login-history.list/' => 'username',
        ];

        foreach ($filters as $url => $filter) {
            $I->amOnPage($url . '?' . http_build_query(['grid-filter' => [$filter => ['x', 'y']]]));
            $I->seeResponseCodeIs(200);
        }

        $I->amOnPage(
            '/admin.user.list/?' . http_build_query(
                [
                    'grid-filter' => [
                        'username' => ['x'],
                        'email' => $user->email,
                    ]],
            ),
        );
        $I->seeResponseCodeIs(200);
        $I->see($user->username);
    }
}
