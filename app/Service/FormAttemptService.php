<?php declare(strict_types=1);

namespace App\Service;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\FormAttemptEntity;
use App\Model\Enum\FormAttemptType;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;

/**
 * Rate limits of public forms: per IP address and per e-mail, the limits of the form are in FormAttemptType.
 */
class FormAttemptService
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
    )
    {
    }

    public function log(FormAttemptType $type, string $email, string $ipAddress) : void
    {
        $attempt = new FormAttemptEntity();
        $attempt->type = $type;
        $attempt->email = mb_strtolower(trim($email));
        $attempt->ipAddress = $ipAddress;

        $this->em->persist($attempt);
        $this->em->flush();
    }

    public function isIpBlocked(FormAttemptType $type, string $ipAddress) : bool
    {
        return $this->isBlocked($type, '_attempt.ipAddress', $ipAddress);
    }

    public function isEmailBlocked(FormAttemptType $type, string $email) : bool
    {
        return $this->isBlocked($type, '_attempt.email', mb_strtolower(trim($email)));
    }

    private function isBlocked(FormAttemptType $type, string $field, string $value) : bool
    {
        $since = new DateTimeImmutable('-' . $type->windowSeconds() . ' seconds');

        $count = $this->em
            ->getRepository(FormAttemptEntity::class)
            ->createQueryBuilder('_attempt')
            ->select('count(_attempt.id)')
            ->where('_attempt.type = :type')
            ->setParameter('type', $type)
            ->andWhere($field . ' = :value')
            ->setParameter('value', $value)
            ->andWhere('_attempt.createdAt >= :since')
            ->setParameter('since', $since, Types::DATETIMETZ_IMMUTABLE)
            ->getQuery()
            ->getSingleScalarResult();

        return $count >= $type->maxAttempts();
    }
}
