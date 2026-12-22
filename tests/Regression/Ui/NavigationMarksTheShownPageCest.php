<?php declare(strict_types=1);

namespace Tests\Regression\Ui;

use Codeception\Util\Locator;
use Tests\Support\RegressionTester;

/**
 * The navigation marks the page that is shown.
 *
 * Symptom: no item of the navigation was marked active on the pages of the account.
 * Cause: the navigation did not mark the page that is shown.
 * Fix: the layout marks the shown item (`.active`) and the dropdown of the profile when its page is shown.
 * Found: 2026-12-07
 * Fails without the fix: no `.dropdown-item.active` would be found on the pages of the profile; not re-run against the old code.
 */
class NavigationMarksTheShownPageCest
{
    public function thePageThatIsShownIsMarkedInTheNavigation(RegressionTester $I) : void
    {
        $user = $I->createUser('inactive');
        $I->login($user->username, RegressionTester::PASSWORD);

        $pages = [
            '/web.user.edit/' => 'Upravit údaje',
            '/web.user.change-password/' => 'Změnit heslo',
            '/web.user.change-email/' => 'Změnit e-mail',
            '/web.user.view/default/' . $user->uuid->toString() => 'Zobrazit profil',
        ];

        foreach ($pages as $page => $item) {
            $I->amOnPage($page);
            $I->see($item, Locator::firstElement('nav#web-navigation .dropdown-item.active'));
            $I->seeElement(Locator::firstElement('nav#web-navigation .dropdown-toggle.active'));
        }

        $I->amOnPage('/web.user.devices/');
        $I->see('Zařízení', Locator::firstElement('nav#web-navigation .nav-link.active'));
        $I->dontSeeElement(Locator::firstElement('nav#web-navigation .dropdown-toggle.active'));
        $I->dontSeeElement(Locator::firstElement('nav#web-navigation .dropdown-item.active'));
    }
}
