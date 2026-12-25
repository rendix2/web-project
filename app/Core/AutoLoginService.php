<?php declare(strict_types=1);

namespace App\Core;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\AutoLoginStep;
use App\Model\Enum\LoginMethod;
use App\Model\Rule\AutoLoginRule;
use App\Service\BrowserNameService;
use App\Service\LoginLogService;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\LockMode;
use Nette\Application\Application;
use Nette\Application\Request;
use Nette\Application\UI\Presenter;
use Nette\Http\IRequest;
use Nette\Http\IResponse;
use Nette\Http\Session;
use Nette\Security\AuthenticationException;
use Nette\Security\User;
use Tracy\ILogger;

/**
 * class AutoLoginService
 *
 * Wired in `config/services.neon` on Application::onRequest - that runs for EVERY request, before its presenter is created, so
 * `$presenter->getUser()->isLoggedIn()` is already true inside the presenter when the cookie worked (and in the test container too).
 *
 * 1) A visitor that is logged in is checked by SessionIdentityService (Nette\Security\IdentityHandler of the authenticators); a
 *    session it refuses (deactivated or deleted account, changed password) is forgotten here.
 * 2) A visitor that is not logged in and has the "stay logged in" cookie: login() - the cookie is checked (AutoLoginAuthenticator) and
 *    REPLACED by a new one. The public side is always silent: a missing or invalid cookie means "not logged in", the page goes on.
 * 3) After a password change the next presenter says why and shows the login (PresenterAccessService).
 * 4) remember() (the login form with "stay logged in"), keepSignedIn() and forget() (the logout) - the only other places that
 *    touch the cookie.
 *
 * @package App\Core
 */
class AutoLoginService
{
    /** the session section that carries "you were signed out because the password changed" to the next presenter */
    public const string NOTICE_SECTION = 'signedOutNotice';

    public const string PASSWORD_CHANGED = 'passwordChanged';

    public function __construct(
        private readonly AutoLoginAuthenticator $autoLoginAuthenticator,
        private readonly AutoLoginTokenService  $tokens,
        private readonly BrowserNameService     $browserName,
        private readonly IdentityFactory        $identities,
        private readonly User                   $user,
        private readonly IRequest               $httpRequest,
        private readonly IResponse              $httpResponse,
        private readonly Session                $session,
        private readonly LoginLogService        $loginLog,
        private readonly AutoLoginRule          $rule,
        private readonly ILogger                $logger,
        private readonly EntityManagerDecorator $em,
    )
    {
    }

    /**
     * "Stay logged in": a new token for the user, its cookie survives closing the browser (a session cookie would vanish with the
     * session and never log anybody in again). The cookie holds the token, the database only its hash.
     *
     * No token when the password is no longer the one of the session: it changed while this request ran, and the change has
     * already deleted the tokens. The row of the user is locked, a change of the password takes the same lock first.
     *
     * @throws DbalException the token could not be saved (the login itself is done)
     */
    public function remember(Presenter $presenter, UserEntity $user, string $ipAddress, ?string $countryCode) : void
    {
        $identity = $presenter->getUser()->getStorage()->getState()[1];
        $token = $this->em
            ->wrapInTransaction(
                function () use ($identity, $user, $ipAddress, $countryCode) : ?string {
                    $this->em->refresh($user, LockMode::PESSIMISTIC_WRITE);

                    if ($identity === null || !$this->identities->isCurrent($identity, $user)) {
                        return null;
                    }

                    return $this->tokens->issue($user, $ipAddress, $countryCode, $this->browserName->current());
                }
            );

        if ($token === null) {
            return;
        }

        $presenter->getHttpResponse()->setCookie(AutoLoginAuthenticator::COOKIE_NAME, $token, $this->lifetime());
        $this->bindDevice($presenter, $this->tokens->find($token)?->id);
    }

    /**
     * The logout: the token of the cookie is deleted from the database and the cookie from the browser. A failed delete does not
     * stop the logout (the authenticator refuses the cookie once it is gone from the browser anyway), it is only logged.
     */
    public function forget(Presenter $presenter) : void
    {
        $cookie = $presenter->getHttpRequest()->getCookie(AutoLoginAuthenticator::COOKIE_NAME);

        // by the device of the session too: a request that restored the session by the cookie has replaced its token, the hash of
        // the cookie it came with finds nothing
        $deviceId = $this->currentDeviceId($presenter);

        try {
            if (is_string($cookie)) {
                $this->tokens->revoke($cookie);
            }

            if ($deviceId !== null) {
                $this->tokens->revokeRecord($deviceId);
            }
        } catch (DbalException $exception) {
            $this->logger->log($exception, ILogger::EXCEPTION);
        }

        $presenter->getHttpResponse()->deleteCookie(AutoLoginAuthenticator::COOKIE_NAME);
    }

    /**
     * The "stay logged in" token of this device; ask BEFORE a password change deletes the tokens.
     */
    public function remembered(Presenter $presenter) : ?UserAutoLoginEntity
    {
        $cookie = $presenter->getHttpRequest()->getCookie(AutoLoginAuthenticator::COOKIE_NAME);

        return is_string($cookie) ? $this->tokens->find($cookie) : null;
    }

    /**
     * The "stay logged in" record of this session, null without one. Taken from the identity, not from the cookie: the request
     * that signs in by the cookie replaces its token, the cookie of that request finds nothing.
     */
    public function currentDeviceId(Presenter $presenter) : ?int
    {
        $identity = $presenter->getUser()->getStorage()->getState()[1];
        $deviceId = $identity?->getData()[IdentityFactory::DEVICE] ?? null;

        return is_int($deviceId) ? $deviceId : null;
    }

    /**
     * Call after the password of a user was changed and saved. When it is the signed in user, this device stays signed in (with
     * a new session id) and stays remembered with a new token; every other session of the user ends at its next request.
     *
     * @throws DbalException the new token could not be saved
     */
    public function keepSignedIn(Presenter $presenter, UserEntity $user, ?UserAutoLoginEntity $remembered) : void
    {
        $signedIn = $presenter->getUser();
        // the identity the session keeps (getIdentity() is the fresh copy of SessionIdentityService)
        $identity = $signedIn->getStorage()->getState()[1];

        if ($identity === null || !$this->rule->staysSignedIn($signedIn->isLoggedIn(), $signedIn->getId(), $user->id)) {
            return;
        }

        $this->identities->refresh($identity, $user);
        // its record was deleted with the other ones, remember() below ties the new one
        $this->identities->bindDevice($identity, null);
        $presenter->getSession()->regenerateId();

        if ($remembered !== null && $this->rule->isRecordOfTheChangedUser($remembered->user->id, $user->id)) {
            $this->remember($presenter, $user, $remembered->ipAddress, $remembered->countryCode);
        }
    }

    /**
     * The signed in user ended their other sessions here: this one takes the new key over, with a new session id.
     */
    public function keepThisSession(Presenter $presenter, UserEntity $user) : void
    {
        $identity = $presenter->getUser()->getStorage()->getState()[1];

        if ($identity === null) {
            return;
        }

        $this->identities->refresh($identity, $user);
        $presenter->getSession()->regenerateId();
    }

    /**
     * The hook of every request (Application::onRequest, before the presenter exists). A request that was answered by the error
     * presenter (a forward) is left alone.
     */
    public function tryLogin(Application $application, Request $request) : void
    {
        $step = $this->rule
            ->step(
                $request->isMethod(Request::Forward),
                $this->isSignedInAfterRefresh(...),
                fn () : bool => $this->user->getStorage()->getState()[0],
            );

        if ($step === AutoLoginStep::ForgetSession) {
            // the session was refused by the identity handler: forget it and the cookie of this device
            $this->user->logout(true);
            $this->httpResponse->deleteCookie(AutoLoginAuthenticator::COOKIE_NAME);
        }

        if ($step === AutoLoginStep::TryCookie) {
            $this->login();
        }
    }

    /**
     * Logs the visitor in by the cookie. A cookie that does not work is deleted. Returns whether the visitor is logged in now.
     */
    public function login() : bool
    {
        $cookie = $this->httpRequest->getCookie(AutoLoginAuthenticator::COOKIE_NAME);

        if (!is_string($cookie)) {
            return false;
        }

        $this->user->setAuthenticator($this->autoLoginAuthenticator);

        try {
            $this->user->login($cookie, '');
        } catch (AuthenticationException) {
            $this->httpResponse->deleteCookie(AutoLoginAuthenticator::COOKIE_NAME);

            return false;
        }

        $entity = $this->tokens->find($cookie);

        if ($entity !== null) {
            $this->loginLog->record($entity->user->id, LoginMethod::RememberMe);
            $rotated = $this->tokens->rotate($entity, $cookie);

            if ($rotated !== null) {
                $this->httpResponse->setCookie(AutoLoginAuthenticator::COOKIE_NAME, $rotated, $this->lifetime());
            }
        }

        return true;
    }

    /**
     * The sign out notice of the password change: true once (and forgotten), the login page says it.
     */
    public function pullPasswordChangedNotice() : bool
    {
        $notice = $this->session->getSection(self::NOTICE_SECTION);

        if ($notice->get(self::PASSWORD_CHANGED) !== true) {
            return false;
        }

        $notice->remove(self::PASSWORD_CHANGED);

        return true;
    }

    private function isSignedInAfterRefresh() : bool
    {
        // the identity is checked again (SessionIdentityService) for every request, also in a test process with one container
        $this->user->refreshStorage();

        return $this->user->isLoggedIn();
    }

    private function bindDevice(Presenter $presenter, ?int $deviceId) : void
    {
        // the identity the session keeps
        $identity = $presenter->getUser()->getStorage()->getState()[1];

        if ($identity !== null) {
            $this->identities->bindDevice($identity, $deviceId);
        }
    }

    private function lifetime() : string
    {
        return UserAutoLoginEntity::LIFETIME_DAYS . ' days';
    }
}
