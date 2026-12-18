<?php declare(strict_types=1);

namespace Tests\Acceptance;

use Codeception\Util\Locator;
use Tests\Support\AcceptanceTester;

/**
 * The pages of the own account are in the dropdown of "Profile (username)" in the navigation.
 */
class AccountMenuCest
{
    public function theAccountPagesAreInTheDropdownOfTheProfile(AcceptanceTester $I) : void
    {
        $I->resizeWindow(1400, 1000);
        $I->amOnPage('/web.user.login/');
        $I->fillField('username', 'TestUsername');
        $I->fillField('password', 'secret');
        $I->click(Locator::find('button', ['name' => 'login']));
        $I->wait(1);

        $toggle = Locator::find('a', ['data-account-toggle' => '1']);

        $urls = [
            'view' => 'web.user.view',
            'edit' => 'web.user.edit',
            'password' => 'web.user.change-password',
            'email' => 'web.user.change-email',
            'logins' => 'web.user.login-history',
        ];

        foreach ($urls as $item => $url) {
            $link = Locator::find('a', ['data-account' => $item]);

            $I->amOnPage('/');
            $I->dontSeeElement($link);
            $I->click($toggle);
            $I->waitForElementVisible($link, 5);
            $I->click($link);
            $I->seeInCurrentUrl($url);
        }

        // the same links are under the cards of the account pages
        $items = [
            'view' => 'web.user.view',
            'password' => 'web.user.change-password',
            'email' => 'web.user.change-email',
        ];

        foreach ($items as $item => $url) {
            $I->amOnPage('/web.user.edit/');
            $I->click(Locator::find('a', ['data-account-link' => $item]));
            $I->seeInCurrentUrl($url);
        }

        $pages = ['/web.user.edit/', '/web.user.change-password/', '/web.user.change-email/', '/web.user.login-history/'];

        foreach ($pages as $page) {
            $this->seeCentredCard($I, $page);
        }

        $I->amOnPage('/web.user.edit/');
        $I->click(Locator::find('a', ['data-account-link' => 'view']));
        $this->seeCentredCard($I, null);
    }

    private function seeCentredCard(AcceptanceTester $I, ?string $page) : void
    {
        if ($page !== null) {
            $I->amOnPage($page);
        }

        $I->wait(1);

        /** @var int $difference */
        $difference = $I->executeJS(
            'const r = document.querySelector(".card").getBoundingClientRect(); '
            . 'return Math.round(Math.abs(r.left - (document.documentElement.clientWidth - r.right)));'
        );

        $I->assertLessThanOrEqual(2, $difference, 'The card is not in the middle of the page.');
    }
}
