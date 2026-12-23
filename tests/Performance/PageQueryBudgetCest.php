<?php declare(strict_types=1);

namespace Tests\Performance;

use Tests\Support\PerformanceTester;

/**
 * A page runs no more SQL statements than its budget. The budgets are what the pages ran on 2026-12-18 plus ONE statement of slack:
 * a new query on a page is a decision (raise the number here, with the reason), not an accident; a page that suddenly needs ten
 * more statements has an N+1 somewhere. The number is deterministic, unlike a time.
 */
class PageQueryBudgetCest
{
    /** url => the most statements the page may run (measured 2026-12-18: 0, 0, 0, 0 / 2, 3, 3, 2 / 3, 4, 3, 1, plus one) */
    private const array BUDGETS = [
        'anonymous' => [
            '/' => 1,
            '/web.user.login/' => 1,
            '/web.user.registration/' => 1,
            '/web.user.forget-password.request/' => 1,
        ],
        'user' => [
            '/web.user.edit/' => 5, // the user, the language of the interface (UserLocaleResolver), the user again, the languages of the select (measured 4 + 1)
            '/web.user.login-history/' => 4,
            '/web.user.devices/' => 4,
            '/web.user.change-email/' => 3,
        ],
        'admin' => [
            '/admin.user.list/' => 4,
            '/admin.login-history.list/' => 5,
            '/admin.role.list/' => 4,
            '/admin.user.create/' => 2,
        ],
    ];

    public function pagesStayWithinTheirBudgets(PerformanceTester $I) : void
    {
        $user = $I->createUser('perfbudget');
        $over = [];

        foreach (self::BUDGETS as $role => $pages) {
            if ($role === 'user') {
                $I->login($user->username, PerformanceTester::PASSWORD);
            } elseif ($role === 'admin') {
                $I->loginAsAdmin();
            }

            foreach ($pages as $url => $budget) {
                $statements = $I->queriesOf(
                    static function () use ($I, $url) : void {
                        $I->amOnPage($url);
                    },
                );
                $I->seeResponseCodeIs(200);

                if (count($statements) > $budget) {
                    $over[] = $role . ' ' . $url . ': ' . count($statements) . ' statements, the budget is ' . $budget . "\n    " . implode(
                        "\n    ",
                        $statements
                    );
                }
            }
        }

        $I->assertSame([], $over, "A page runs more SQL statements than its budget:\n" . implode("\n", $over));
    }
}
