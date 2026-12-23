<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Core\AutoLoginAuthenticator;
use App\Core\AutoLoginTokenService;
use App\Model\Entity\UserAutoLoginEntity;
use Codeception\Util\Locator;
use DateTimeImmutable;
use Nette\Http\IResponse;
use Nette\Security\AuthenticationException;
use Tests\Support\Http\Response;
use Tests\Support\IntegrationTester;

/**
 * "Stay logged in": the tokens (only their hash is stored, an expired one is gone, a used one is replaced), the authenticator of
 * the cookie and AutoLoginService::tryLogin() - the hook of every request (Application::onRequest, config/services.neon).
 */
class AutoLoginServicesCest
{
    public function aTokenIsStoredAsItsHashAndRotated(IntegrationTester $I) : void
    {
        $user = $I->createUser('intoken');
        $tokens = $I->grabService(AutoLoginTokenService::class);

        $token = $tokens->issue($user, '127.0.0.1', 'Local', 'Firefox');
        $entity = $tokens->find($token);

        $I->assertNotNull($entity);
        $I->assertSame(hash('sha256', $token), $entity->tokenHash);
        $I->assertNotSame($token, $entity->tokenHash);

        $rotated = $tokens->rotate($entity);
        $I->assertNotSame($token, $rotated);
        $I->assertNull($tokens->find($token), 'The old token still works.');
        $I->assertNotNull($tokens->find($rotated));

        $tokens->revoke($rotated);
        $I->assertNull($tokens->find($rotated));
    }

    public function anExpiredTokenIsDeleted(IntegrationTester $I) : void
    {
        $user = $I->createUser('inexptoken');
        $tokens = $I->grabService(AutoLoginTokenService::class);

        $token = $tokens->issue($user, '127.0.0.1', null, null);
        $entity = $tokens->find($token);
        $I->assertNotNull($entity);
        $entity->validUntil = new DateTimeImmutable('-1 minute');
        $I->em()->flush();

        $I->assertNull($tokens->find($token));
        $I->assertSame(0, $I->em()->getRepository(UserAutoLoginEntity::class)->count(['user' => $user->id]));
    }

    public function theAuthenticatorLetsInOnlyAnActiveUserWithValidToken(IntegrationTester $I) : void
    {
        $user = $I->createUser('inauth', true, 'Normal');
        $tokens = $I->grabService(AutoLoginTokenService::class);
        $authenticator = $I->grabService(AutoLoginAuthenticator::class);

        $identity = $authenticator->authenticate($tokens->issue($user, '127.0.0.1', null, null), '');
        $I->assertSame($user->id, $identity->getId());
        $I->assertSame(['Normal'], $identity->getRoles());

        $I->expectThrowable(AuthenticationException::class, static fn () => $authenticator->authenticate('no-such-token', ''));

        $token = $tokens->issue($user, '127.0.0.1', null, null);
        $user->isActive = false;
        $I->em()->flush();

        $I->expectThrowable(AuthenticationException::class, static fn () => $authenticator->authenticate($token, ''));
        $I->assertSame(0, $I->em()->getRepository(UserAutoLoginEntity::class)->count(['user' => $user->id]), 'An inactive user kept his tokens.');
    }

    public function everyRequestLogsInByTheCookieAndOutTheDeactivatedUser(IntegrationTester $I) : void
    {
        $user = $I->createUser('intrylogin');
        $token = $I->grabService(AutoLoginTokenService::class)->issue($user, '127.0.0.1', null, null);

        $response = $this->response($I);

        $I->setCookie(AutoLoginAuthenticator::COOKIE_NAME, 'not-a-token');
        $I->amOnPage('/web.user.login/');
        $I->dontSee('Již jste přihlášeni.');
        $I->assertTrue($response->isCookieDeleted(AutoLoginAuthenticator::COOKIE_NAME), 'A cookie that does not work stayed.');

        $I->setCookie(AutoLoginAuthenticator::COOKIE_NAME, $token);
        $I->amOnPage('/web.user.login/');
        $I->see('Již jste přihlášeni.');

        $user->isActive = false;
        $I->em()->flush();

        $I->amOnPage('/web.user.login/');
        $I->dontSee('Již jste přihlášeni.');
        $I->assertSame(0, $I->em()->getRepository(UserAutoLoginEntity::class)->count(['user' => $user->id]));
    }

    /**
     * The cookie itself, seen through Tests\Support\Http\Response (the response of contributte/codeception drops the cookies; from bb ecafe6b,
     * approved by the user 2026-12-23): the sign in with "stay logged in" sets it for the whole lifetime, the sign out deletes it and the token.
     */
    public function theLoginFormSetsTheCookieAndTheLogoutDeletesIt(IntegrationTester $I) : void
    {
        $user = $I->createUser('inremembercookie');
        $response = $this->response($I);

        // redirects are not followed: the next request would forget the cookies of this one
        $I->stopFollowingRedirects();
        $I->amOnPage('/web.user.login/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-loginForm']),
            [
                'username' => $user->username,
                'password' => IntegrationTester::PASSWORD,
                'stayLoggedIn' => true,
            ],
        );

        $cookie = $response->sentCookie(AutoLoginAuthenticator::COOKIE_NAME);
        $I->assertNotNull($cookie, 'The login set no cookie.');
        // nothing of the protection of Nette's defaults (httpOnly, SameSite=Lax, secure by the configuration) is switched off
        $I->assertSame(
            [null, null, null, null, null],
            [$cookie['path'], $cookie['domain'], $cookie['secure'], $cookie['httpOnly'], $cookie['sameSite']],
        );
        $I->assertSame(UserAutoLoginEntity::LIFETIME_DAYS . ' days', $cookie['time']);
        $I->assertNotNull($I->grabService(AutoLoginTokenService::class)->find($cookie['value']));

        $I->setCookie(AutoLoginAuthenticator::COOKIE_NAME, $cookie['value']);
        $I->amOnPage('/web.user.logout/');
        $I->submitForm(Locator::find('form', ['id' => 'frm-logoutForm']), [], 'logout');

        $I->assertTrue($response->isCookieDeleted(AutoLoginAuthenticator::COOKIE_NAME), 'The logout left the cookie.');
        $I->assertNull($I->grabService(AutoLoginTokenService::class)->find($cookie['value']));
    }

    private function response(IntegrationTester $I) : Response
    {
        $response = $I->grabService(IResponse::class);
        $I->assertInstanceOf(Response::class, $response);

        return $response;
    }
}
