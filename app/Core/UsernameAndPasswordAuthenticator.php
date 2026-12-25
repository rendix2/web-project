<?php declare(strict_types=1);

namespace App\Core;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserEntity;
use App\Model\Enum\LoginVerdict;
use App\Model\Rule\LoginRule;
use App\Service\UserLoginAttemptCheckService;
use App\Service\UserPasswordService;
use Nette\Http\IRequest;
use Nette\Security\AuthenticationException;
use Nette\Security\Authenticator;
use Nette\Security\IdentityHandler;
use Nette\Security\IIdentity;
use Nette\Security\Passwords;

/**
 * The login by username and password. It does not reveal which accounts exist (account enumeration): an unknown username and
 * a wrong password get the same message (INVALID_CREDENTIALS), and an unknown username costs a password hash too, so it does
 * not answer faster. "The account is not active" is said only after the right password of that account.
 */
class UsernameAndPasswordAuthenticator implements Authenticator, IdentityHandler
{
    public const string INVALID_CREDENTIALS = 'web-user-login.error.invalidCredentials';

    public const string NOT_ACTIVE = 'web-user-login.error.userNotActive';

    public function __construct(
        private readonly EntityManagerDecorator       $em,
        private readonly Passwords                    $passwords,
        private readonly UserLoginAttemptCheckService $userLoginAttemptCheckService,
        private readonly IRequest                     $request,
        private readonly IdentityFactory              $identities,
        private readonly SessionIdentityService       $sessionIdentities,
        private readonly UserPasswordService          $userPasswords,
        private readonly LoginRule $rule,
    )
    {
    }

    public function authenticate(string $username, #[\SensitiveParameter] string $password) : IIdentity
    {
        $ip = $this->request->getRemoteAddress() ?? '0.0.0.0';

        // counted before the password is looked at (see claim())
        $attempt = $this->userLoginAttemptCheckService->claim($username, $ip);

        if ($attempt instanceof LoginVerdict) {
            throw new AuthenticationException((string) $attempt->errorKey());
        }

        $userEntity = $this->em->getRepository(UserEntity::class)->findOneByUsername($username);
        $isActive = false;
        $storedHash = null;

        if ($userEntity !== null) {
            $isActive = $userEntity->isActive;
            $storedHash = $userEntity->password;
        } else {
            // the same work as the check of a real password: an unknown username must not answer faster
            $this->passwords->hash($password);
        }

        $verdict = $this->rule
            ->verdict(
                $storedHash,
                $isActive,
                fn (string $hash) : bool => $this->passwords->verify($password, $hash),
            );

        if ($verdict->isFailedAttempt()) {
            $this->userLoginAttemptCheckService->describe($attempt);
        } elseif ($verdict !== LoginVerdict::Allowed) {
            $this->userLoginAttemptCheckService->release($attempt);
        }

        if ($verdict !== LoginVerdict::Allowed || $userEntity === null) {
            // the visitor knows the password of an inactive account: telling him why he cannot log in reveals nothing
            throw new AuthenticationException((string) $verdict->errorKey());
        }

        $this->userLoginAttemptCheckService->clearAttempts($username);

        // before the identity is made: it remembers a fingerprint of the hash
        if ($this->userPasswords->rehashIfNeeded($userEntity, $password)) {
            $this->em->flush();
        }

        return $this->identities->create($userEntity);
    }

    public function sleepIdentity(IIdentity $identity) : IIdentity
    {
        return $identity;
    }

    public function wakeupIdentity(IIdentity $identity) : ?IIdentity
    {
        return $this->sessionIdentities->wakeup($identity);
    }
}
