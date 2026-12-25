<?php declare(strict_types=1);

namespace App\Model\Facade;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Entity\UserEntity;
use App\Model\Rule\DeviceRule;
use Doctrine\DBAL\Exception as DbalException;
use Psr\Clock\ClockInterface;

/**
 * The devices of a user that stay signed in (their "stay logged in" records) and signing them out. A session started by such a
 * record ends with it at its next request (Core/SessionIdentityService).
 *
 * @package App\Model\Facade
 */
class SignedInDevicesFacade
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly ClockInterface $clock,
        private readonly DeviceRule $deviceRule,
    )
    {
    }

    /**
     * @return list<UserAutoLoginEntity> the valid ones, the newest first
     */
    public function devicesOf(UserEntity $user) : array
    {
        /** @var list<UserAutoLoginEntity> $devices */
        $devices = $this->em
            ->getRepository(UserAutoLoginEntity::class)
            ->createQueryBuilder('_autoLogin')
            ->where('_autoLogin.user = :user')
            ->andWhere('_autoLogin.validUntil >= :now')
            ->setParameter('user', $user)
            ->setParameter(
                'now',
                $this->clock
                    ->now(),
                'datetimetz_immutable',
            )
            ->orderBy('_autoLogin.createdAt', 'DESC')
            ->addOrderBy('_autoLogin.id', 'DESC')
            ->getQuery()
            ->getResult();

        return $devices;
    }

    /**
     * Signs out one device of the user; false when the user has no such device (somebody else's is never touched).
     *
     * @throws DbalException
     */
    public function signOut(UserEntity $user, int $deviceId) : bool
    {
        /** @var ?UserAutoLoginEntity $device */
        $device = $this->em
            ->getRepository(UserAutoLoginEntity::class)
            ->createQueryBuilder('_device')
            ->where('_device.id = :id')
            ->setParameter('id', $deviceId)
            ->andWhere('_device.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getOneOrNullResult();

        if ($device === null) {
            return false;
        }

        $user->autoLogins->removeElement($device);
        $this->em->remove($device);
        $this->em->flush();

        return true;
    }

    /**
     * Signs out every device of the user but the given one (none given = all) and ends every session, also one without "stay
     * logged in"; the session that asks goes on by AutoLoginService::keepThisSession().
     *
     * @throws DbalException
     */
    public function signOutOthers(UserEntity $user, ?int $keptDeviceId) : void
    {
        foreach ($this->em->getRepository(UserAutoLoginEntity::class)->findBy(['user' => $user]) as $device) {
            if (!$this->deviceRule->isThisDevice($device->id, $keptDeviceId)) {
                $user->autoLogins->removeElement($device);
                $this->em->remove($device);
            }
        }

        $user->newSessionKey();

        $this->em->flush();
    }
}
