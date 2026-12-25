<?php declare(strict_types=1);

namespace Tests\E2E;

use App\Model\Entity\UserEntity;
use Codeception\Util\Locator;
use Tests\Support\E2ETester;

/**
 * Way 11: registering with an address that has an account says so and offers a new activation e-mail, whose link replaces the old one; the
 * chosen language stays in every link of the page.
 */
class ResendActivationAndLanguageCest
{
    public function aNewActivationLinkReplacesTheOldOne(E2ETester $I) : void
    {
        $tag = 'e2eresend' . random_int(100000, 999999);
        $email = $tag . '@example.com';
        $this->register($I, $tag, $email);
        $user = $I->em()->getRepository(UserEntity::class)->findOneBy(['username' => $tag]);
        $I->assertNotNull($user);
        $I->trackCreatedEntity(UserEntity::class, $user->id);
        $first = $I->linkInSentMail($email, '/web.user.activation/');

        // the same address again: it says that the account exists, offers the way out and makes no second account
        $second = $tag . 'b';
        $this->register($I, $second, $email, false);
        $I->waitForMessage('Účet s tímto e-mailem už existuje. Co s tím:');
        $I->see('Přihlásit se');
        $I->see('Obnovit zapomenuté heslo');
        $I->assertNull($I->em()->getRepository(UserEntity::class)->findOneBy(['username' => $second]));
        $I->assertCount(1, $I->em()->getRepository(UserEntity::class)->findBy(['email' => $email]));

        $I->click('Poslat nový aktivační e-mail');
        $I->waitForElement(Locator::find('form', ['id' => 'frm-resendForm']), 10);
        $I->fillField('email', $email);
        $I->click(Locator::find('button', ['name' => 'send']));
        $I->waitForMessage('Pokud účet s touto adresou čeká na aktivaci, poslali jsme na ni nový odkaz.');

        // a second mail with ANOTHER key; the first link is dead, the second one activates
        $I->assertSame(2, $I->countSentMails($email));
        $newest = $I->linkInSentMail($email, '/web.user.activation/');
        $I->assertNotSame($first, $newest);
        $I->assertMatchesRegularExpression('~^/web\.user\.activation/\?userId=' . $user->id . '&key=[0-9a-f]{64}$~', $newest);

        $I->amOnPage($first);
        $I->fillField(Locator::find('input', ['id' => 'frm-activateForm-password']), E2ETester::PASSWORD);
        $I->click(Locator::find('button', ['name' => 'activate']));
        $I->waitForMessage('Tento aktivační odkaz je neplatný nebo vypršel.');
        $kept = $I->reload(UserEntity::class, $user->id);
        $I->assertNotNull($kept);
        $I->assertFalse($kept->isActive);

        $I->amOnPage($newest);
        $I->fillField(Locator::find('input', ['id' => 'frm-activateForm-password']), E2ETester::PASSWORD);
        $I->click(Locator::find('button', ['name' => 'activate']));
        $I->waitForMessage('Váš účet byl úspěšně aktivován, nyní se můžete přihlásit.');
        $activated = $I->reload(UserEntity::class, $user->id);
        $I->assertNotNull($activated);
        $I->assertTrue($activated->isActive);
    }

    public function theChosenLanguageStaysInTheLinks(E2ETester $I) : void
    {
        $I->amOnPage('/web.user.login/');
        $I->click('EN');
        $I->waitForMessage('Log in');
        $I->seeInCurrentUrl('locale=en');

        // a link of the page keeps it and the next page speaks English too
        $I->click('Sign up');
        $I->waitForMessage('Registration');
        $I->seeInCurrentUrl('/web.user.registration/');
        $I->seeInCurrentUrl('locale=en');
        $I->dontSee('Registrace');

        $I->click('SK');
        $I->waitForMessage('Registrácia');
        $I->seeInCurrentUrl('locale=sk');
        $I->dontSeeInCurrentUrl('locale=en');
    }

    private function register(E2ETester $I, string $username, string $email, bool $expectCreated = true) : void
    {
        $I->amOnPage('/web.user.registration/');
        $I->fillField('name', 'Eva');
        $I->fillField('surname', 'Novakova');
        $I->fillField('username', $username);
        $I->fillField('email', $email);
        $I->fillField('password', E2ETester::PASSWORD);
        $I->fillField('password2', E2ETester::PASSWORD);
        $I->click(Locator::find('button', ['name' => 'send']));

        if ($expectCreated) {
            $I->waitForMessage('Uživatel ' . $username . ' byl vytvořen');
        }
    }
}
