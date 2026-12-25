<?php declare(strict_types=1);

namespace Tests\E2E;

use App\Model\Entity\UserActivationEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserLoginEntity;
use Codeception\Util\Locator;
use Tests\Support\E2ETester;

/**
 * Way 1: a visitor registers, cannot sign in before the activation, opens the link from the mail, signs in. The activation link works once.
 */
class RegistrationToLoginCest
{
    public function aVisitorRegistersActivatesAndSignsIn(E2ETester $I) : void
    {
        $tag = 'e2ereg' . random_int(100000, 999999);
        $email = $tag . '@example.com';

        $I->amOnPage('/web.user.registration/');
        $I->fillField('name', 'Eva');
        $I->fillField('surname', 'Novakova');
        $I->fillField('username', $tag);
        $I->fillField('email', $email);
        $I->fillField('password', E2ETester::PASSWORD);
        $I->fillField('password2', E2ETester::PASSWORD);
        $I->click(Locator::find('button', ['name' => 'send']));
        $I->waitForMessage('Uživatel ' . $tag . ' byl vytvořen');

        // the account is made, waiting for the activation
        $user = $I->em()->getRepository(UserEntity::class)->findOneBy(['username' => $tag]);
        $I->assertNotNull($user);
        $I->trackCreatedEntity(UserEntity::class, $user->id);
        $I->assertFalse($user->isActive);
        $I->assertSame('Eva', $user->name);
        $I->assertSame('Novakova', $user->surname);
        $I->assertSame($email, $user->email);
        $I->assertNotSame(E2ETester::PASSWORD, $user->password);
        $I->assertCount(1, $I->em()->getRepository(UserActivationEntity::class)->findBy(['user' => $user->id]));

        // ONE mail with ONE link of this account
        $I->assertSame(1, $I->countSentMails($email));
        $link = $I->linkInSentMail($email, '/web.user.activation/');
        $I->assertMatchesRegularExpression('~^/web\.user\.activation/\?userId=' . $user->id . '&key=[0-9a-f]{64}$~', $link);

        // the right password of an account that is not active is refused with the reason
        $I->sendLoginForm($tag, E2ETester::PASSWORD);
        $I->waitForMessage('Účet není aktivní.');
        $I->assertSame([], $I->em()->getRepository(UserLoginEntity::class)->findBy(['user' => $user->id]));

        // opening the link (a mail scanner does) activates nothing, the button does
        $I->amOnPage($link);
        $I->seeElement(Locator::find('form', ['id' => 'frm-activateForm']));
        $waiting = $I->reload(UserEntity::class, $user->id);
        $I->assertNotNull($waiting);
        $I->assertFalse($waiting->isActive);
        $I->assertCount(1, $I->em()->getRepository(UserActivationEntity::class)->findBy(['user' => $user->id]));

        $I->fillField(Locator::find('input', ['id' => 'frm-activateForm-password']), E2ETester::PASSWORD);
        $I->click(Locator::find('button', ['name' => 'activate']));
        $I->waitForMessage('Váš účet byl úspěšně aktivován, nyní se můžete přihlásit.');
        $activated = $I->reload(UserEntity::class, $user->id);
        $I->assertNotNull($activated);
        $I->assertTrue($activated->isActive);
        $I->assertSame([], $I->em()->getRepository(UserActivationEntity::class)->findBy(['user' => $user->id]));

        // and the user signs in: ONE recorded login
        $I->signInInBrowser($tag, E2ETester::PASSWORD);
        $I->assertCount(1, $I->em()->getRepository(UserLoginEntity::class)->findBy(['user' => $user->id]));
    }

    public function theActivationLinkWorksOnce(E2ETester $I) : void
    {
        $tag = 'e2eonce' . random_int(100000, 999999);
        $email = $tag . '@example.com';

        $I->amOnPage('/web.user.registration/');
        $I->fillField('name', 'Eva');
        $I->fillField('surname', 'Novakova');
        $I->fillField('username', $tag);
        $I->fillField('email', $email);
        $I->fillField('password', E2ETester::PASSWORD);
        $I->fillField('password2', E2ETester::PASSWORD);
        $I->click(Locator::find('button', ['name' => 'send']));
        $I->waitForMessage('Uživatel ' . $tag . ' byl vytvořen');

        $user = $I->em()->getRepository(UserEntity::class)->findOneBy(['username' => $tag]);
        $I->assertNotNull($user);
        $I->trackCreatedEntity(UserEntity::class, $user->id);
        $link = $I->linkInSentMail($email, '/web.user.activation/');

        $I->amOnPage($link);
        $I->fillField(Locator::find('input', ['id' => 'frm-activateForm-password']), E2ETester::PASSWORD);
        $I->click(Locator::find('button', ['name' => 'activate']));
        $I->waitForMessage('Váš účet byl úspěšně aktivován');

        // the second press of the same link is no activation, the account stays as it is
        $I->amOnPage($link);
        $I->fillField(Locator::find('input', ['id' => 'frm-activateForm-password']), E2ETester::PASSWORD);
        $I->click(Locator::find('button', ['name' => 'activate']));
        $I->waitForMessage('Tento aktivační odkaz je neplatný nebo vypršel.');
        $I->dontSee('Váš účet byl úspěšně aktivován');
        $again = $I->reload(UserEntity::class, $user->id);
        $I->assertNotNull($again);
        $I->assertTrue($again->isActive);
    }
}
