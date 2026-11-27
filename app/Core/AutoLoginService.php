<?php declare(strict_types=1);

namespace App\Core;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Entity\UserEntity;
use App\Service\BrowserNameService;
use App\UI\Admin\AdminBasePresenter;
use Doctrine\DBAL\Exception as DbalException;
use Nette\Application\Application;
use Nette\Application\IPresenter;
use Nette\Application\UI\Presenter;
use Nette\Security\AuthenticationException;
use Tracy\Debugger;
use Tracy\ILogger;

/**
 * class AutoLoginService
 *
 * Wired in Bootstrap::runWebApplication() on Application::onPresenter - that runs for EVERY request, right after the presenter is
 * created and before its run(), so `$presenter->getUser()->isLoggedIn()` is already true inside the presenter when the cookie worked.
 *
 * 1) A visitor that is logged in: a user that was deactivated (or deleted) since the session started is logged out now, his tokens
 *    are deleted. Deactivating a user therefore ends his sessions at the very next request.
 * 2) A visitor that is not logged in and has the "stay logged in" cookie: login() - the cookie is checked (AutoLoginAuthenticator) and
 *    REPLACED by a new one. The public side is always silent: a missing or invalid cookie means "not logged in", the page goes on.
 *    The admin has to be logged in, AdminBasePresenter::startup() calls login() itself and answers 401.
 * 3) A session whose password has changed since the sign in is ended too, and the next presenter tells why (NOTICE_SECTION,
 *    UI\LocalizedPresenter). The device that changed the password calls keepSignedIn().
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
        private readonly EntityManagerDecorator $em,
        private readonly BrowserNameService     $browserName,
        private readonly IdentityFactory        $identities,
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

    public function tryLogin(Application $application, IPresenter $presenter) : void
    {
        if (!$presenter instanceof Presenter) {
            return;
        }

        if ($presenter->getUser()->isLoggedIn()) {
            $this->endOutdatedSession($presenter);

            return;
        }

        if ($presenter instanceof AdminBasePresenter) {
            return;
        }

        $this->login($presenter);
    }

    /**
     * Logs the visitor in by the cookie. A cookie that does not work is deleted. Returns whether the visitor is logged in now.
     */
    public function login(Presenter $presenter) : bool
    {
        $user = $presenter->getUser();
        $cookie = $presenter->getHttpRequest()->getCookie(AutoLoginAuthenticator::COOKIE_NAME);

        if (!is_string($cookie)) {
            return false;
        }

        $user->setAuthenticator($this->autoLoginAuthenticator);

        try {
            $user->login($cookie, '');
        } catch (AuthenticationException) {
            $presenter->getHttpResponse()->deleteCookie(AutoLoginAuthenticator::COOKIE_NAME);

            return false;
        }

        $entity = $this->tokens->find($cookie);

        if ($entity !== null) {
            $presenter->getHttpResponse()->setCookie(AutoLoginAuthenticator::COOKIE_NAME, $this->tokens->rotate($entity), $this->lifetime());
        }

        return true;
    }

    /**
     * Signs the visitor out when the account was deactivated or deleted, or its password changed since the sign in.
     */
    private function endOutdatedSession(Presenter $presenter) : void
    {
        $user = $presenter->getUser();
        $id = $user->getId();

        $userEntity = is_scalar($id) ? $this->em->getRepository(UserEntity::class)->findOneBy(['id' => $id]) : null;

        $identity = $user->getIdentity();

        if ($userEntity !== null && $userEntity->isActive) {
            if ($identity === null || $this->identities->isCurrent($identity, $userEntity)) {
                return;
            }

            $presenter->getSession(self::NOTICE_SECTION)->set(self::PASSWORD_CHANGED, true);
        } elseif ($userEntity !== null) {
            // the tokens of a changed password are deleted by the change itself, a new one of that device must survive
            $this->tokens->revokeAll($userEntity);
        }

        $user->logout(true);
        $presenter->getHttpResponse()->deleteCookie(AutoLoginAuthenticator::COOKIE_NAME);
    }

    private function lifetime() : string
    {
        return UserAutoLoginEntity::LIFETIME_DAYS . ' days';
    }
}
