<?php declare(strict_types=1);

namespace Tests\Functional;

use Codeception\Util\Locator;
use Tests\Support\FunctionalTester;

/**
 * Regression (2026-12-08): the home page showed the password "Secret", the fixtures set "secret".
 */
class HomePageDemoAccountCest
{
    public function theShownAccountCanSignIn(FunctionalTester $I) : void
    {
        $I->amOnPage('/');
        $username = $I->grabTextFrom(Locator::find('code', ['data-demo-username']));
        $password = $I->grabTextFrom(Locator::find('code', ['data-demo-password']));

        $I->amOnPage('/web.user.login/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-loginForm']),
            [
                'username' => $username,
                'password' => $password,
            ],
        );

        $I->amOnPage('/web.user.edit/');
        $I->seeInCurrentUrl('/web.user.edit/');
    }
}
