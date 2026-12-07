<?php declare(strict_types=1);

namespace Tests\Integration;

use Tests\Support\IntegrationTester;

/**
 * The navigation of the public part (UI/Web/@layout.latte). The language switcher needs real requests (the translator of a
 * test container keeps the first language): Functional/LanguageSwitchCest.
 */
class WebNavigationCest
{
    private const string NAVIGATION = '#web-navigation';

    public function aVisitorFindsLoginAndRegistration(IntegrationTester $I) : void
    {
        $I->amOnPage('/');

        $I->see('Přihlášení', self::NAVIGATION);
        $I->see('Registrace', self::NAVIGATION);
        $I->dontSee('Odhlásit se', self::NAVIGATION);
        $I->dontSee('Administrace', self::NAVIGATION);

        $I->click('Registrace', self::NAVIGATION);
        $I->seeInCurrentUrl('/web.user.registration/');
    }

    public function aSignedInUserReachesTheAccountPagesAndLogsOut(IntegrationTester $I) : void
    {
        $user = $I->createUser('innav');
        $I->login($user->username, IntegrationTester::PASSWORD);

        $I->dontSee('Administrace', self::NAVIGATION);

        foreach (['Zobrazit profil' => '/web.user.view/', 'Upravit údaje' => '/web.user.edit/', 'Změnit heslo' => '/web.user.change-password/', 'Změnit e-mail' => '/web.user.change-email/'] as $link => $url) {
            $I->click($link, self::NAVIGATION);
            $I->seeResponseCodeIs(200);
            $I->seeInCurrentUrl($url);
        }

        $I->click('Odhlásit se', self::NAVIGATION);
        $I->see('Přihlášení', self::NAVIGATION);
        $I->dontSee('Odhlásit se', self::NAVIGATION);
    }

    public function anAdminHasTheLinkToTheAdministration(IntegrationTester $I) : void
    {
        $I->loginAsAdmin();

        $I->click('Administrace', self::NAVIGATION);
        $I->seeResponseCodeIs(200);
        $I->seeInCurrentUrl('/admin.user.list/');
    }
}
