<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Entity\LanguageEntity;
use App\Model\Entity\UserEntity;
use Codeception\Util\Locator;
use Tests\Support\IntegrationTester;

/**
 * The language of the interface (from bb; the order is the decision of the user 2026-12-23): the language in the address (`?locale=`)
 * first, then the language of the settings of the signed in user, then the default one (cs, for a guest). The setting of a user is
 * the column `language_id`, changed on `Web:User:Edit`.
 */
class UserInterfaceLanguageCest
{
    public function aGuestSeesTheDefaultLanguage(IntegrationTester $I) : void
    {
        $I->amOnPage('/web.user.login/');
        $I->see('Uživatelské jméno');
        $I->dontSee('Username');
    }

    public function addressChoosesLanguageForGuest(IntegrationTester $I) : void
    {
        $I->amOnPage('/web.user.login/?locale=en');
        $I->see('Username');
        $I->dontSee('Uživatelské jméno');
    }

    public function aSignedInUserSeesTheLanguageOfHisSettings(IntegrationTester $I) : void
    {
        $user = $this->userWith($I, 'en');

        $this->signIn($I, $user);
        $I->see('Successfully logged in');

        $I->amOnPage('/web.user.edit/');
        $I->see('Edit profile');
        $I->dontSee('Editace');
    }

    public function theAddressWinsOverSettingsOfTheUser(IntegrationTester $I) : void
    {
        $user = $this->userWith($I, 'en');
        $this->signIn($I, $user);

        $I->amOnPage('/web.user.edit/?locale=sk');
        $I->see('Úprava');
        $I->dontSee('Edit profile');
    }

    public function languageChosenInTheProfileApplies(IntegrationTester $I) : void
    {
        $user = $this->userWith($I, 'cs');
        $this->signIn($I, $user);
        $english = $I->em()->getRepository(LanguageEntity::class)->findOneBy(['locale' => 'en']);
        $I->assertNotNull($english);

        $I->amOnPage('/web.user.edit/');
        $I->see('Editace');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-editForm']),
            [
                'name' => 'In',
                'surname' => 'Process',
                'language' => (string) $english->id,
            ],
        );

        $I->amOnPage('/web.user.edit/');
        $I->see('Edit profile');
        $I->assertSame('en', $I->reload(UserEntity::class, $user->id)?->language->locale);
    }

    public function languageThatDoesNotExistIsRefused(IntegrationTester $I) : void
    {
        $user = $this->userWith($I, 'cs');
        $this->signIn($I, $user);

        $I->amOnPage('/web.user.edit/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-editForm']),
            [
                'name' => 'In',
                'surname' => 'Process',
                'language' => '999999999',
            ],
        );

        $I->assertSame('cs', $I->reload(UserEntity::class, $user->id)?->language->locale, 'A forged language changed nothing.');
    }

    private function userWith(IntegrationTester $I, string $locale) : UserEntity
    {
        $user = $I->createUser('lang');
        $language = $I->em()->getRepository(LanguageEntity::class)->findOneBy(['locale' => $locale]);
        $I->assertNotNull($language);
        $user->language = $language;
        $I->em()->flush();

        return $user;
    }

    private function signIn(IntegrationTester $I, UserEntity $user) : void
    {
        $I->amOnPage('/web.user.login/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-loginForm']),
            [
                'username' => $user->username,
                'password' => IntegrationTester::PASSWORD,
            ],
        );
    }
}
