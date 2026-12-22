<?php declare(strict_types=1);

namespace Tests\Security\Csrf;

use App\Model\Entity\UserActivationEntity;
use App\Model\Entity\UserEntity;
use DateTimeImmutable;
use Nette\Http\IRequest;
use Tests\Support\Http\Request;
use Tests\Support\SecurityTester;

/**
 * A form is not processed when the request comes from another site. The forms carry no `_token_` (no `addProtection()`): since
 * nette/application 3.3 a form refuses a request whose `Sec-Fetch-Site` is not same-origin (`Form::$crossOrigin` is off). The probe is
 * the login of an existing user with the right password sent as a cross-site request: the answer must still be "not signed in".
 */
class FormsRefuseAPostFromAnotherSiteCest
{
    public function theLoginWithTheRightPasswordWithoutDoesNotSignIn(SecurityTester $I) : void
    {
        $user = $I->createUser('sectoken');

        $I->amOnPage('/web.user.login/');
        $request = $I->grabService(IRequest::class);
        assert($request instanceof Request);
        $request->comeFromAnotherSite();
        $I->sendAjaxPostRequest(
            '/web.user.login/?do=loginForm-submit',
            [
                'username' => $user->username,
                'password' => SecurityTester::PASSWORD,
                'login' => 'Přihlásit',
            ],
        );

        $I->amOnPage('/web.user.edit/');
        $I->seeInCurrentUrl('/web.user.login/');
    }

    public function aSignOutFromAnotherSiteDoesNotSignOut(SecurityTester $I) : void
    {
        $user = $I->createUser('seclogout');
        $I->login($user->username, SecurityTester::PASSWORD);

        $request = $I->grabService(IRequest::class);
        assert($request instanceof Request);
        $request->comeFromAnotherSite();
        $I->sendAjaxPostRequest('/web.user.logout/?do=logoutForm-submit', ['logout' => '1']);

        $I->amOnPage('/web.user.edit/');
        $I->dontSeeInCurrentUrl('/web.user.login/');
    }

    public function anActivationFromAnotherSiteDoesNotActivate(SecurityTester $I) : void
    {
        $user = $I->createUser('secactivate', false);
        $activation = new UserActivationEntity(new DateTimeImmutable());
        $activation->user = $user;
        $key = 'cross-site-key-' . $user->username;
        $activation->activationKeyHash = hash('sha256', $key);
        $I->em()->persist($activation);
        $I->em()->flush();

        $I->amOnPage('/web.user.activation/?userId=' . $user->id . '&key=' . $key);
        $request = $I->grabService(IRequest::class);
        assert($request instanceof Request);
        $request->comeFromAnotherSite();
        $I->sendAjaxPostRequest(
            '/web.user.activation/?userId=' . $user->id . '&key=' . $key . '&do=activateForm-submit',
            ['activate' => '1'],
        );

        $kept = $I->reload(UserEntity::class, $user->id);
        $I->assertNotNull($kept);
        $I->assertFalse($kept->isActive, 'A request of another site activated the account.');
    }
}
