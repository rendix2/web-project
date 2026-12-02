<?php declare(strict_types=1);

namespace App\Model\Facade;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\FormAttemptEntity;
use App\Model\Entity\GeoIpCacheEntity;
use App\Model\Entity\UserActivationEntity;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Entity\UserEmailChangeRequestEntity;
use App\Model\Entity\UserLoginAttemptEntity;
use App\Model\Entity\UserPasswordRequestAttemptEntity;
use App\Model\Entity\UserPasswordRequestEntity;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;

/**
 * The use-case "throw away what has expired" (`bin/console app:cleanup`).
 *
 * @package App\Model\Facade
 */
class CleanupFacade
{
    /** the records of attempts (the limits look at minutes and hours back) */
    private const string ATTEMPTS = '-30 days';

    /** an expired activation stays this long: without it a new activation e-mail cannot be asked for */
    private const string ACTIVATIONS = '-30 days';

    /** GeoIpService asks again after 7 days anyway */
    private const string GEO_IP = '-7 days';

    public function __construct(
        private readonly EntityManagerDecorator $em,
    )
    {
    }

    /**
     * @return array<string, int> what => how many rows were deleted
     */
    public function cleanUp() : array
    {
        $now = new DateTimeImmutable();
        $attempts = new DateTimeImmutable(self::ATTEMPTS);
        $activations = new DateTimeImmutable(self::ACTIVATIONS);
        $geoIp = new DateTimeImmutable(self::GEO_IP);

        return [
            'login attempts' => $this->count(
                $this->em->createQueryBuilder()
                    ->delete(UserLoginAttemptEntity::class, '_row')
                    ->where('_row.createdAt < :limit')
                    ->setParameter('limit', $attempts, Types::DATETIMETZ_IMMUTABLE)
                    ->getQuery()
                    ->execute()
            ),
            'password reset attempts' => $this->count(
                $this->em->createQueryBuilder()
                    ->delete(UserPasswordRequestAttemptEntity::class, '_row')
                    ->where('_row.createdAt < :limit')
                    ->setParameter('limit', $attempts, Types::DATETIMETZ_IMMUTABLE)
                    ->getQuery()
                    ->execute()
            ),
            'form attempts' => $this->count(
                $this->em->createQueryBuilder()
                    ->delete(FormAttemptEntity::class, '_row')
                    ->where('_row.createdAt < :limit')
                    ->setParameter('limit', $attempts, Types::DATETIMETZ_IMMUTABLE)
                    ->getQuery()
                    ->execute()
            ),
            'password reset requests' => $this->count(
                $this->em->createQueryBuilder()
                    ->delete(UserPasswordRequestEntity::class, '_row')
                    ->where('_row.validUntil < :limit')
                    ->setParameter('limit', $now, Types::DATETIMETZ_IMMUTABLE)
                    ->getQuery()
                    ->execute()
            ),
            'e-mail change requests' => $this->count(
                $this->em->createQueryBuilder()
                    ->delete(UserEmailChangeRequestEntity::class, '_row')
                    ->where('_row.validUntil < :limit')
                    ->setParameter('limit', $now, Types::DATETIMETZ_IMMUTABLE)
                    ->getQuery()
                    ->execute()
            ),
            'stay logged in tokens' => $this->count(
                $this->em->createQueryBuilder()
                    ->delete(UserAutoLoginEntity::class, '_row')
                    ->where('_row.validUntil < :limit')
                    ->setParameter('limit', $now, Types::DATETIMETZ_IMMUTABLE)
                    ->getQuery()
                    ->execute()
            ),
            'activations' => $this->count(
                $this->em->createQueryBuilder()
                    ->delete(UserActivationEntity::class, '_row')
                    ->where('_row.validUntil < :limit')
                    ->setParameter('limit', $activations, Types::DATETIMETZ_IMMUTABLE)
                    ->getQuery()
                    ->execute()
            ),
            // updatedAt is empty until the address is looked up again
            'geo ip cache' => $this->count(
                $this->em->createQueryBuilder()
                    ->delete(GeoIpCacheEntity::class, '_row')
                    ->where('COALESCE(_row.updatedAt, _row.createdAt) < :limit')
                    ->setParameter('limit', $geoIp, Types::DATETIMETZ_IMMUTABLE)
                    ->getQuery()
                    ->execute()
            ),
        ];
    }

    private function count(mixed $deleted) : int
    {
        return is_int($deleted) ? $deleted : 0;
    }
}
