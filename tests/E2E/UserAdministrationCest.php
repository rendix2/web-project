<?php declare(strict_types=1);

namespace Tests\E2E;

use App\Model\Entity\UserEntity;
use Codeception\Util\Locator;
use Tests\Support\E2ETester;

/**
 * Way 4: an administrator creates an account that signs in, then deactivates it and the user is refused with the reason.
 */
class UserAdministrationCest
{
    public function anAdministratorCreatesAndDeactivatesAnAccount(E2ETester $I) : void
    {
        $tag = 'e2eadm' . random_int(100000, 999999);
        $other = $I->createUser('e2ebystander');

        $I->signInInBrowser('TestUsername', 'secret');
        $I->amOnPage('/admin.user.create/');
        $I->fillField('name', 'Petr');
        $I->fillField('surname', 'Svoboda');
        $I->fillField('username', $tag);
        $I->fillField('email', $tag . '@example.com');
        $I->fillField('password', E2ETester::PASSWORD);
        $I->fillField('password2', E2ETester::PASSWORD);
        $I->checkOption('isActive');
        $I->click(Locator::find('button', ['name' => 'send']));
        $I->waitForMessage('Uživatel ' . $tag . ' úspěšně vytvořen');

        $user = $I->em()->getRepository(UserEntity::class)->findOneBy(['username' => $tag]);
        $I->assertNotNull($user);
        $I->trackCreatedEntity(UserEntity::class, $user->id);
        $I->assertTrue($user->isActive);
        $I->assertSame('Petr', $user->name);
        $I->assertSame('Svoboda', $user->surname);

        // the account signs in
        $I->signOutInBrowser();
        $I->signInInBrowser($tag, E2ETester::PASSWORD);
        $I->signOutInBrowser();

        // the administrator deactivates exactly this account
        $I->signInInBrowser('TestUsername', 'secret');
        $I->amOnPage('/admin.user.edit/default/' . $user->uuid->toString());
        // the page has more forms with a button of this name: the context is the form of the details
        $form = Locator::find('form', ['id' => 'frm-userDetails-form']);
        $I->seeElement($form);
        $I->uncheckOption(Locator::find('input', ['id' => 'frm-userDetails-form-isActive']));
        $I->click('Uložit', $form);
        $I->waitForMessage('Uživatel ' . $tag . ' byl uložen');

        $deactivated = $I->reload(UserEntity::class, $user->id);
        $I->assertNotNull($deactivated);
        $I->assertFalse($deactivated->isActive);
        $bystander = $I->reload(UserEntity::class, $other->id);
        $I->assertNotNull($bystander);
        $I->assertTrue($bystander->isActive);

        // the deactivated user is refused with the reason, the other one still signs in
        $I->signOutInBrowser();
        $I->sendLoginForm($tag, E2ETester::PASSWORD);
        $I->waitForMessage('Účet není aktivní.');
        $I->signInInBrowser($other->username, E2ETester::PASSWORD);
    }
}
