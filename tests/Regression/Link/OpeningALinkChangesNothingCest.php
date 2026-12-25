<?php declare(strict_types=1);

namespace Tests\Regression\Link;

use App\Model\Entity\UserActivationEntity;
use App\Model\Entity\UserEmailChangeRequestEntity;
use App\Model\Entity\UserEntity;
use Codeception\Util\Locator;
use DateTimeImmutable;
use Nette\Utils\Random;
use Tests\Support\RegressionTester;

/**
 * Opening the link of a mail (or the address of the sign out) is a GET and changes nothing; the button of the page does.
 *
 * Symptom: a mail scanner (or a prefetch, an image on another site) that opened the activation link activated the account, the link of a new
 * e-mail changed the e-mail of the account, and the address `/web.user.logout/` signed the visitor out.
 * Cause: `ActivationPresenter`, `ConfirmEmailPresenter` and `LogoutPresenter` did the change in `actionDefault()`.
 * Fix: the same as `CancelEmailChange`: the address shows a page with a form, the change is the handler of the form (a POST of the signal).
 * Found: 2026-12-22 (the list of open tasks of the project).
 * Fails without the fix: the account is active, the e-mail is the new one and the user is signed out after the GET.
 */
class OpeningALinkChangesNothingCest
{
    public function openingTheActivationLinkDoesNotActivate(RegressionTester $I) : void
    {
        $user = $I->createUser('reglinkact', false);
        $activation = new UserActivationEntity(new DateTimeImmutable());
        $activation->user = $user;
        $key = Random::generate(64, '0-9a-f');
        $activation->activationKeyHash = hash('sha256', $key);
        $I->em()->persist($activation);
        $I->em()->flush();

        $I->amOnPage('/web.user.activation/?userId=' . $user->id . '&key=' . $key);
        $I->seeResponseCodeIs(200);
        $I->seeElement(Locator::find('form', ['id' => 'frm-activateForm']));

        $opened = $I->reload(UserEntity::class, $user->id);
        $I->assertNotNull($opened);
        $I->assertFalse($opened->isActive, 'Opening the link activated the account.');
        $I->assertSame(1, $I->em()->getRepository(UserActivationEntity::class)->count(['user' => $user->id]), 'Opening the link used the activation.');

        $I->submitForm(Locator::find('form', ['id' => 'frm-activateForm']), ['password' => RegressionTester::PASSWORD]);
        $pressed = $I->reload(UserEntity::class, $user->id);
        $I->assertNotNull($pressed);
        $I->assertTrue($pressed->isActive, 'The button did not activate the account.');
    }

    public function openingTheLinkOfTheNewEmailDoesNotChangeIt(RegressionTester $I) : void
    {
        $user = $I->createUser('reglinkmail');
        $old = $user->email;
        $new = 'new.' . $old;
        $token = Random::generate(64, '0-9a-f');

        $request = new UserEmailChangeRequestEntity(new DateTimeImmutable());
        $request->user = $user;
        $request->newEmail = $new;
        $request->tokenHash = hash('sha256', $token);
        $request->cancelTokenHash = hash('sha256', 'cancel' . $token);
        $request->validUntil = new DateTimeImmutable('+1 hour');
        $I->em()->persist($request);
        $I->em()->flush();

        $I->amOnPage('/web.user.confirm-email/?userId=' . $user->id . '&key=' . $token);
        $I->seeResponseCodeIs(200);
        $I->seeElement(Locator::find('form', ['id' => 'frm-confirmForm']));

        $opened = $I->reload(UserEntity::class, $user->id);
        $I->assertNotNull($opened);
        $I->assertSame($old, $opened->email, 'Opening the link changed the e-mail.');
        $I->assertSame(1, $I->em()->getRepository(UserEmailChangeRequestEntity::class)->count(['user' => $user->id]), 'Opening the link used the request.');

        $I->submitForm(Locator::find('form', ['id' => 'frm-confirmForm']), []);
        $pressed = $I->reload(UserEntity::class, $user->id);
        $I->assertNotNull($pressed);
        $I->assertSame($new, $pressed->email, 'The button did not change the e-mail.');
    }

    public function openingTheAddressOfTheSignOutDoesNotSignOut(RegressionTester $I) : void
    {
        $user = $I->createUser('reglinkout');
        $I->login($user->username, RegressionTester::PASSWORD);

        $I->amOnPage('/web.user.logout/');
        $I->seeElement(Locator::find('form', ['id' => 'frm-logoutForm']));
        $I->amOnPage('/web.user.edit/');
        $I->dontSeeInCurrentUrl('/web.user.login/');

        $I->amOnPage('/web.user.logout/');
        $I->submitForm(Locator::find('form', ['id' => 'frm-logoutForm']), []);
        $I->seeLoginIsRequired('/web.user.edit/');
    }
}
