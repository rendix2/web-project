<?php declare(strict_types=1);

namespace Tests\Functional;

use Tests\Support\FunctionalTester;

/**
 * From bb (2026-12-22, discussion of the template). The forms have no CSRF token: nette/application 3.3 refuses a form that the browser
 * says was sent by another site. Here over real HTTP, with the request of the web server (the Security suite replaces the request).
 */
class CrossSiteFormsAreRefusedCest
{
    public function aLoginFormOfAnotherSiteSignsNobodyIn(FunctionalTester $I) : void
    {
        $user = $I->createPlainUser();
        $credentials = [
            'username' => $user->username,
            'password' => FunctionalTester::PASSWORD,
        ];

        $I->amOnPage('/web.user.login/');
        $I->haveHttpHeader('Sec-Fetch-Site', 'cross-site');
        $I->submitForm('#frm-loginForm', $credentials);
        $I->unsetHttpHeader('Sec-Fetch-Site');
        $I->amOnPage('/web.user.login/');
        $I->seeElement('#frm-loginForm');

        // the same form of this site signs in
        $I->haveHttpHeader('Sec-Fetch-Site', 'same-origin');
        $I->submitForm('#frm-loginForm', $credentials);
        $I->dontSeeElement('#frm-loginForm');
        $I->unsetHttpHeader('Sec-Fetch-Site');
    }
}
