<?php declare(strict_types=1);

namespace App\Core;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\SessionVerdict;
use App\Model\Rule\SessionRule;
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
        private readonly SessionRule $rule,
    )
    {
    }

    /**
     * The identity with the current roles of the user, null = signed out.
     */
    public function wakeup(IIdentity $identity) : ?IIdentity
    {
        $user = $this->em->getRepository(UserEntity::class)->findOneBy(['id' => $identity->getId()]);
        $deviceId = $identity->getData()[IdentityFactory::DEVICE] ?? null;

        $verdict = $this->rule
            ->decide(
                $user !== null,
                $user !== null && $user->isActive,
                $user !== null && $this->identities->isCurrent($identity, $user),
                $user !== null && $this->identities->hasCurrentSessionKey($identity, $user),
                is_int($deviceId) ? $deviceId : null,
                function (int $id) use ($user) : bool {
                    if ($user === null) {
                        return false;
                    }

                    $device = $this->em
                        ->getRepository(UserAutoLoginEntity::class)
                        ->createQueryBuilder('_device')
                        ->where('_device.id = :id')
                        ->setParameter('id', $id)
                        ->andWhere('_device.user = :user')
                        ->setParameter('user', $user)
                        ->getQuery()
                        ->getOneOrNullResult();

                    return $device !== null;
                },
            );

        if ($user !== null && $verdict === SessionVerdict::Deactivated) {
            $this->tokens->revokeAll($user);
        }

        if ($verdict === SessionVerdict::PasswordChanged) {
            // the tokens of a changed password were deleted by the change itself, a new one of that device must survive
            $this->session->getSection(AutoLoginService::NOTICE_SECTION)->set(AutoLoginService::PASSWORD_CHANGED, true);
        }

        if ($user === null || $verdict !== SessionVerdict::Valid) {
            // the account is gone or off, the password changed, or the user signed this device out (SignedInDevicesFacade)
            return null;
        }

        // a fresh one, as the documentation of IdentityHandler shows: the current roles and username
        return $this->identities->create($user);
    }
}
