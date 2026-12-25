<?php declare(strict_types=1);

namespace App\Model\Facade;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\FormAttemptEntity;
use App\Model\Entity\GeoIpCacheEntity;
use App\Model\Entity\UserActivationEntity;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Entity\UserEmailChangeRequestEntity;
use App\Model\Entity\UserLoginAttemptEntity;
use App\Model\Entity\UserLoginEntity;
use App\Model\Entity\UserPasswordRequestAttemptEntity;
use App\Model\Entity\UserPasswordRequestEntity;
use App\Model\Rule\RetentionRule;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Psr\Clock\ClockInterface;

/**
 * The use-case "throw away what has expired" (`bin/console app:cleanup`).
 *
 * @package App\Model\Facade
 */
class CleanupFacade
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly ClockInterface $clock,
        private readonly RetentionRule $retention,
    )
    {
    }

    /**
     * @return array<string, int> what => how many rows were deleted
     */
    public function cleanUp() : array
    {
        $now = $this->clock->now();
        $attempts = $this->retention->attemptsOlderThan($now);
        $activations = $this->retention->activationsExpiredBefore($now);
        $geoIp = $this->retention->geoIpOlderThan($now);
        $expired = $this->retention->expiredBefore($now);

        // first: the accounts take their activation with them (the database cascades)
        $unactivated = $this->deleteNeverActivated($activations);

        return [
            'accounts never activated' => $unactivated,
            'login attempts' => $this->count(
                $this->em
                    ->createQueryBuilder()
                    ->delete(UserLoginAttemptEntity::class, '_row')
                    ->where('_row.createdAt < :limit')
                    ->setParameter('limit', $attempts, Types::DATETIMETZ_IMMUTABLE)
                    ->getQuery()
                    ->execute()
            ),
            'password reset attempts' => $this->count(
                $this->em
                    ->createQueryBuilder()
                    ->delete(UserPasswordRequestAttemptEntity::class, '_row')
                    ->where('_row.createdAt < :limit')
                    ->setParameter('limit', $attempts, Types::DATETIMETZ_IMMUTABLE)
                    ->getQuery()
                    ->execute()
            ),
            'form attempts' => $this->count(
                $this->em
                    ->createQueryBuilder()
                    ->delete(FormAttemptEntity::class, '_row')
                    ->where('_row.createdAt < :limit')
                    ->setParameter('limit', $attempts, Types::DATETIMETZ_IMMUTABLE)
                    ->getQuery()
                    ->execute()
            ),
            'password reset requests' => $this->count(
                $this->em
                    ->createQueryBuilder()
                    ->delete(UserPasswordRequestEntity::class, '_row')
                    ->where('_row.validUntil < :limit')
                    ->setParameter('limit', $expired, Types::DATETIMETZ_IMMUTABLE)
                    ->getQuery()
                    ->execute()
            ),
            'e-mail change requests' => $this->count(
                $this->em
                    ->createQueryBuilder()
                    ->delete(UserEmailChangeRequestEntity::class, '_row')
                    ->where('_row.validUntil < :limit')
                    ->setParameter('limit', $expired, Types::DATETIMETZ_IMMUTABLE)
                    ->getQuery()
                    ->execute()
            ),
            'stay logged in tokens' => $this->count(
                $this->em
                    ->createQueryBuilder()
                    ->delete(UserAutoLoginEntity::class, '_row')
                    ->where('_row.validUntil < :limit')
                    ->setParameter('limit', $expired, Types::DATETIMETZ_IMMUTABLE)
                    ->getQuery()
                    ->execute()
            ),
            'activations' => $this->count(
                $this->em
                    ->createQueryBuilder()
                    ->delete(UserActivationEntity::class, '_row')
                    ->where('_row.validUntil < :limit')
                    ->setParameter('limit', $activations, Types::DATETIMETZ_IMMUTABLE)
                    ->getQuery()
                    ->execute()
            ),
            // updatedAt is empty until the address is looked up again
            'geo ip cache' => $this->count(
                $this->em
                    ->createQueryBuilder()
                    ->delete(GeoIpCacheEntity::class, '_row')
                    ->where('COALESCE(_row.updatedAt, _row.createdAt) < :limit')
                    ->setParameter('limit', $geoIp, Types::DATETIMETZ_IMMUTABLE)
                    ->getQuery()
                    ->execute()
            ),
        ];
    }

    /**
     * An inactive account whose activation expired long ago: nobody can activate it any more, and it keeps its username and e-mail.
     * An account an administrator deactivated has no activation (UserEntity::forgetActivationDecidedByAdmin()) and stays, and so
     * does any account with a sign of use, whatever rows it has left.
     */
    private function deleteNeverActivated(DateTimeImmutable $expiredBefore) : int
    {
        /** @var list<UserActivationEntity> $activations */
        $activations = $this->em
            ->getRepository(UserActivationEntity::class)
            ->createQueryBuilder('_activation')
            ->addSelect('_user')
            ->join('_activation.user', '_user')
            ->where('_activation.validUntil < :limit')
            ->setParameter('limit', $expiredBefore, Types::DATETIMETZ_IMMUTABLE)
            ->andWhere('_user.isActive = :active')
            ->setParameter('active', false)
            // a sign of use: changed after the registration (an activation, a new password, an administrator) or signed in
            ->andWhere('_user.updatedAt IS NULL')
            ->andWhere('NOT EXISTS (SELECT _login.id FROM ' . UserLoginEntity::class . ' _login WHERE _login.user = _user)')
            ->getQuery()
            ->getResult();

        $users = [];

        foreach ($activations as $activation) {
            $users[$activation->user->id] = $activation->user;
        }

        foreach ($users as $user) {
            $this->em->remove($user);
        }

        $this->em->flush();

        return count($users);
    }

    private function count(mixed $deleted) : int
    {
        // a DELETE answers the number of the rows, Query::execute() only does not say so
        assert(is_int($deleted));

        return $deleted;
    }
}
