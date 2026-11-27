<?php declare(strict_types=1);

namespace Tests\Acceptance;

use Codeception\Util\Locator;
use Tests\Support\AcceptanceTester;

/**
 * Real browser (Selenium / Chrome): the login form of the fixture admin user.
 */
class LoginCest
{
    public function loginPageRenders(AcceptanceTester $I) : void
    {
        $I->amOnPage('/web.user.login/');
        $I->seeElement(Locator::find('form', ['id' => 'frm-loginForm']));
        $I->dontSeeElement(Locator::find('*', ['id' => 'tracy-bs']));
    }

    public function adminCanLogIn(AcceptanceTester $I) : void
    {
        $I->amOnPage('/web.user.login/');
        $I->fillField('username', 'TestUsername');
        $I->fillField('password', 'secret');
        $I->click(Locator::find('button', ['name' => 'login']));
        $I->wait(1);
        $I->dontSeeElement(Locator::find('*', ['id' => 'tracy-bs']));
    }
}
