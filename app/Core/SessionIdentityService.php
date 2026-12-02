<?php declare(strict_types=1);

namespace App\Core;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Entity\UserEntity;
use Nette\Http\Session;
use Nette\Security\IIdentity;

/**
 * What Nette\Security\IdentityHandler of the authenticators does: every time the signed in identity is read from the session it is
 * checked against the database. A deactivated or deleted account and a changed password end the session; the roles are the
 * current ones (a removed role stops working at the next request).
 *
 * @package App\Core
 */
class SessionIdentityService
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly IdentityFactory        $identities,
        private readonly AutoLoginTokenService  $tokens,
        private readonly Session                $session,
    )
    {
    }

    /**
     * The identity with the current roles of the user, null = signed out.
     */
    public function wakeup(IIdentity $identity) : ?IIdentity
    {
        $user = $this->em->getRepository(UserEntity::class)->findOneBy(['id' => $identity->getId()]);

        if ($user === null) {
            return null;
        }

        if (!$user->isActive) {
            $this->tokens->revokeAll($user);

            return null;
        }

        if (!$this->identities->isCurrent($identity, $user)) {
            // the tokens of a changed password were deleted by the change itself, a new one of that device must survive
            $this->session->getSection(AutoLoginService::NOTICE_SECTION)->set(AutoLoginService::PASSWORD_CHANGED, true);

            return null;
        }

        $deviceId = $identity->getData()[IdentityFactory::DEVICE] ?? null;

        if (is_int($deviceId) && $this->em->getRepository(UserAutoLoginEntity::class)->findOneBy(['id' => $deviceId, 'user' => $user]) === null) {
            // the user signed this device out (SignedInDevicesFacade)
            return null;
        }

        // a fresh one, as the documentation of IdentityHandler shows: the current roles and username
        return $this->identities->create($user);
    }
}
