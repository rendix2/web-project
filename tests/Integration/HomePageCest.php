<?php declare(strict_types=1);

namespace Tests\Integration;

use Codeception\Util\Locator;
use Tests\Support\IntegrationTester;

/**
 * The home page. This suite runs without the debug mode, as the production does.
 */
class HomePageCest
{
    private const string ACTIONS = '[data-home-actions]';

    public function theDemoAccountsAreNotShownOutsideDevelopment(IntegrationTester $I) : void
    {
        $I->amOnPage('/');

        $I->seeResponseCodeIs(200);
        $I->dontSeeElement(Locator::firstElement('*[data-development]'));
        $I->dontSee('TestUsername');
        $I->dontSee('secret');
    }

    public function theButtonsFollowWhoIsSignedIn(IntegrationTester $I) : void
    {
        $I->amOnPage('/');
        $I->see('Přihlášení', self::ACTIONS);
        $I->see('Registrace', self::ACTIONS);

        $user = $I->createUser('inhome');
        $I->login($user->username, IntegrationTester::PASSWORD);
        $I->amOnPage('/');
        $I->see('Zobrazit profil', self::ACTIONS);
        $I->dontSee('Přihlášení', self::ACTIONS);
        $I->dontSee('Administrace', self::ACTIONS);
    }

    public function anAdministratorGoesToTheAdministration(IntegrationTester $I) : void
    {
        $I->loginAsAdmin();
        $I->amOnPage('/');

        $I->see('Administrace', self::ACTIONS);
    }
}
