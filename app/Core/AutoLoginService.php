<?php declare(strict_types=1);

namespace App\Core;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Entity\UserEntity;
use App\Service\BrowserNameService;
use Doctrine\DBAL\Exception as DbalException;
use Nette\Application\Application;
use Nette\Application\Request;
use Nette\Application\UI\Presenter;
use Nette\Http\IRequest;
use Nette\Http\IResponse;
use Nette\Http\Session;
use Nette\Security\AuthenticationException;
use Nette\Security\User;
use Tracy\Debugger;
use Tracy\ILogger;

/**
 * class AutoLoginService
 *
 * Wired in `config/services.neon` on Application::onRequest - that runs for EVERY request, before its presenter is created, so
 * `$presenter->getUser()->isLoggedIn()` is already true inside the presenter when the cookie worked (and in the test container too).
 *
 * 1) A visitor that is logged in: a user that was deactivated (or deleted) since the session started is logged out now, his tokens
 *    are deleted. Deactivating a user therefore ends his sessions at the very next request.
 * 2) A visitor that is not logged in and has the "stay logged in" cookie: login() - the cookie is checked (AutoLoginAuthenticator) and
 *    REPLACED by a new one. The public side is always silent: a missing or invalid cookie means "not logged in", the page goes on.
 *    A page that needs a role is guarded by PresenterAccessService (401 when this did not log the visitor in).
 * 3) A session whose password has changed since the sign in is ended too, and the request becomes the login page, which tells why
 *    (NOTICE_SECTION, LoginPresenter). The device that changed the password calls keepSignedIn().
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

    /** the page a visitor with an outdated session lands on */
    private const string LOGIN_PRESENTER = 'Web:User:Login';

    public function __construct(
        private readonly AutoLoginAuthenticator $autoLoginAuthenticator,
        private readonly AutoLoginTokenService  $tokens,
        private readonly EntityManagerDecorator $em,
        private readonly BrowserNameService     $browserName,
        private readonly IdentityFactory        $identities,
        private readonly User                   $user,
        private readonly IRequest               $httpRequest,
        private readonly IResponse              $httpResponse,
        private readonly Session                $session,
    )
    {
    }

    /**
     * "Stay logged in": a new token for the user, its cookie survives closing the browser (a session cookie would vanish with the
     * session and never log anybody in again). The cookie holds the token, the database only its hash.
     *
     * @throws DbalException the token could not be saved (the login itself is done)
     */
    public function remember(Presenter $presenter, UserEntity $user, string $ipAddress, ?string $countryCode) : void
    {
        $token = $this->tokens->issue($user, $ipAddress, $countryCode, $this->browserName->current());

        $presenter->getHttpResponse()->setCookie(AutoLoginAuthenticator::COOKIE_NAME, $token, $this->lifetime());
    }

    /**
     * The logout: the token of the cookie is deleted from the database and the cookie from the browser. A failed delete does not
     * stop the logout (the authenticator refuses the cookie once it is gone from the browser anyway), it is only logged.
     */
    public function forget(Presenter $presenter) : void
    {
        $cookie = $presenter->getHttpRequest()->getCookie(AutoLoginAuthenticator::COOKIE_NAME);

        if (is_string($cookie)) {
            try {
                $this->tokens->revoke($cookie);
            } catch (DbalException $exception) {
                Debugger::log($exception, ILogger::EXCEPTION);
            }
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
     * Call after the password of a user was changed and saved. When it is the signed in user, this device stays signed in (with
     * a new session id) and stays remembered with a new token; every other session of the user ends at its next request.
     *
     * @throws DbalException the new token could not be saved
     */
    public function keepSignedIn(Presenter $presenter, UserEntity $user, ?UserAutoLoginEntity $remembered) : void
    {
        $signedIn = $presenter->getUser();
        $identity = $signedIn->getIdentity();

        if (!$signedIn->isLoggedIn() || $identity === null || $signedIn->getId() !== $user->id) {
            return;
        }

        $this->identities->refresh($identity, $user);
        $presenter->getSession()->regenerateId();

        if ($remembered !== null && $remembered->user->id === $user->id) {
            $this->remember($presenter, $user, $remembered->ipAddress, $remembered->countryCode);
        }
    }

    /**
     * The hook of every request (Application::onRequest, before the presenter exists). A request that was answered by the error
     * presenter (a forward) is left alone.
     */
    public function tryLogin(Application $application, Request $request) : void
    {
        if ($request->isMethod(Request::Forward)) {
            return;
        }

        if (!$this->user->isLoggedIn()) {
            $this->login();

            return;
        }

        if ($this->endOutdatedSession()) {
            // the visitor is told why on the login page instead of the page he asked for
            $request->setPresenterName(self::LOGIN_PRESENTER)->setParameters(['action' => 'default'])->setMethod('GET')->setPost([]);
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
            $this->httpResponse->setCookie(AutoLoginAuthenticator::COOKIE_NAME, $this->tokens->rotate($entity), $this->lifetime());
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

    /**
     * Signs the visitor out when the account was deactivated or deleted, or its password changed since the sign in. Returns whether
     * it was the password change (the visitor is told).
     */
    private function endOutdatedSession() : bool
    {
        $id = $this->user->getId();

        $userEntity = is_scalar($id) ? $this->em->getRepository(UserEntity::class)->findOneBy(['id' => $id]) : null;

        $identity = $this->user->getIdentity();
        $passwordChanged = false;

        if ($userEntity !== null && $userEntity->isActive) {
            if ($identity === null || $this->identities->isCurrent($identity, $userEntity)) {
                return false;
            }

            $this->session->getSection(self::NOTICE_SECTION)->set(self::PASSWORD_CHANGED, true);
            $passwordChanged = true;
        } elseif ($userEntity !== null) {
            // the tokens of a changed password are deleted by the change itself, a new one of that device must survive
            $this->tokens->revokeAll($userEntity);
        }

        $this->user->logout(true);
        $this->httpResponse->deleteCookie(AutoLoginAuthenticator::COOKIE_NAME);

        return $passwordChanged;
    }

    private function lifetime() : string
    {
        return UserAutoLoginEntity::LIFETIME_DAYS . ' days';
    }
}
