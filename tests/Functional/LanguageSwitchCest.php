<?php declare(strict_types=1);

namespace Tests\Functional;

use Codeception\Util\Locator;
use Tests\Support\FunctionalTester;

/**
 * The language switcher of the navigation: the chosen language stays in every next link (App\Core\LocaleRouter).
 */
class LanguageSwitchCest
{
    private const string NAVIGATION = '#web-navigation';

    public function theChosenLanguageStaysOnTheNextPages(FunctionalTester $I) : void
    {
        $I->amOnPage('/web.user.login/');
        $I->click('EN', self::NAVIGATION);
        $I->seeInCurrentUrl('locale=en');
        $I->see('Sign up', self::NAVIGATION);

        $I->click('Sign up', self::NAVIGATION);
        $I->seeInCurrentUrl('/web.user.registration/');
        $I->seeInCurrentUrl('locale=en');
        $I->seeElement(Locator::find('html', ['lang' => 'en']));

        $I->click('SK', self::NAVIGATION);
        $I->see('Prihlásenie', self::NAVIGATION);
        $I->seeElement(Locator::find('html', ['lang' => 'sk']));
    }

    public function anUnknownLanguageFallsBackToCzech(FunctionalTester $I) : void
    {
        $I->amOnPage('/web.user.login/?locale=xx');

        $I->seeResponseCodeIs(200);
        $I->see('Přihlášení', self::NAVIGATION);
    }
}
