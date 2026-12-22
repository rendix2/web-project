<?php declare(strict_types=1);

namespace Tests\Security\Session;

use Codeception\Util\Locator;
use Nette\Http\Session;
use Tests\Support\SecurityTester;

/**
 * The session cookie cannot be read by a script, is not sent along a request of another site, and the session id is taken only from the
 * cookie (never from the address); a signed out visitor has no session identity any more.
 */
class SessionIsHardenedCest
{
    /**
     * Nette\Http\Session starts hardened (httponly, strict mode, only cookies, SameSite Lax) and getOptions() returns what the configuration
     * changed: an option that is missing is the safe default, an option that is there must not undo it.
     */
    public function theCookieOfTheSessionIsHardened(SecurityTester $I) : void
    {
        $options = $I->grabService(Session::class)->getOptions();

        $I->assertTrue((bool) ($options['cookie_httponly'] ?? true), 'The session cookie is readable by a script.');
        $I->assertContains($options['cookie_samesite'] ?? 'Lax', ['Lax', 'Strict'], 'The session cookie is sent along requests of other sites.');
        $I->assertTrue((bool) ($options['use_only_cookies'] ?? true), 'The session id may come from the address.');
        $I->assertTrue((bool) ($options['use_strict_mode'] ?? true), 'The server accepts a session id it did not make.');
    }

    public function aSignedOutVisitorHasNoIdentity(SecurityTester $I) : void
    {
        $user = $I->createUser('sesout');
        $I->login($user->username, SecurityTester::PASSWORD);
        $I->amOnPage('/web.user.edit/');
        $I->seeResponseCodeIs(200);
        $I->dontSeeInCurrentUrl('/web.user.login/');

        $I->amOnPage('/web.user.logout/');
        $I->submitForm(Locator::find('form', ['id' => 'frm-logoutForm']), []);
        $I->seeLoginIsRequired('/web.user.edit/');
    }

    public function aDeactivatedAccountIsSignedOutAtItsNextRequest(SecurityTester $I) : void
    {
        $user = $I->createUser('sesdeact');
        $I->login($user->username, SecurityTester::PASSWORD);
        $I->amOnPage('/web.user.edit/');
        $I->dontSeeInCurrentUrl('/web.user.login/');

        $user->isActive = false;
        $I->em()->flush();

        $I->seeLoginIsRequired('/web.user.edit/');
    }
}
