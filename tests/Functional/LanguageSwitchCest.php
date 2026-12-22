<?php declare(strict_types=1);

namespace Tests\Functional;

use Codeception\Util\Locator;
use Tests\Support\FunctionalTester;

/**
 * The language switcher of the navigation: the chosen language stays in every next link (App\Core\LocaleRouter).
 */
class LanguageSwitchCest
{
    public function theChosenLanguageStaysOnTheNextPages(FunctionalTester $I) : void
    {
        $I->amOnPage('/web.user.login/');
        $I->click('EN', $this->navigation());
        $I->seeInCurrentUrl('locale=en');
        $I->see('Sign up', $this->navigation());

        $I->click('Sign up', $this->navigation());
        $I->seeInCurrentUrl('/web.user.registration/');
        $I->seeInCurrentUrl('locale=en');
        $I->seeElement(Locator::find('html', ['lang' => 'en']));

        $I->click('SK', $this->navigation());
        $I->see('Prihlásenie', $this->navigation());
        $I->seeElement(Locator::find('html', ['lang' => 'sk']));
    }

    public function anUnknownLanguageFallsBackToCzech(FunctionalTester $I) : void
    {
        $I->amOnPage('/web.user.login/?locale=xx');

        $I->seeResponseCodeIs(200);
        $I->see('Přihlášení', $this->navigation());
    }

    private function navigation() : string
    {
        return Locator::find('*', ['id' => 'web-navigation']);
    }
}
