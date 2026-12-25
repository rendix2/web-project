<?php declare(strict_types=1);

namespace App\Service;

use App\Database\AttemptLock;
use App\Database\EntityManagerDecorator;
use App\Model\Entity\FormAttemptEntity;
use App\Model\Enum\FormAttemptType;
use App\Model\Rule\AttemptLimitRule;
use Doctrine\DBAL\Types\Types;
use Psr\Clock\ClockInterface;

/**
 * Rate limits of public forms: per IP address and per e-mail, the limits of the form are in FormAttemptType.
 */
class FormAttemptService
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly ClockInterface $clock,
        private readonly AttemptLimitRule $limits,
        private readonly AttemptLock $lock,
    )
    {
    }

    /**
     * Whether the form may be used; if so the attempt is counted in the same step, so two at once do not both take the last one.
     * What is limited (IP address, e-mail) is said by the type.
     */
    public function claim(FormAttemptType $type, string $email, string $ipAddress) : bool
    {
        $keys = [];

        if ($type->limitsIp()) {
            $keys[] = $type->value . ':ip:' . $ipAddress;
        }

        if ($type->limitsEmail()) {
            $keys[] = $type->value . ':email:' . $this->limits->emailKey($email);
        }

        return $this->lock
            ->synchronized(
                $keys,
                function () use ($type, $email, $ipAddress) : bool {
                    $ipBlocked = $type->limitsIp() && $this->isIpBlocked($type, $ipAddress);

                    if ($ipBlocked || ($type->limitsEmail() && $this->isEmailBlocked($type, $email))) {
                        return false;
                    }

                    $this->log($type, $email, $ipAddress);

                    return true;
                },
            );
    }

    public function log(FormAttemptType $type, string $email, string $ipAddress) : void
    {
        $attempt = new FormAttemptEntity($this->clock->now());
        $attempt->type = $type;
        $attempt->email = $this->limits->emailKey($email);
        $attempt->ipAddress = $ipAddress;

        $this->em->persist($attempt);
        $this->em->flush();
    }

    /**
     * Forgets the attempts of an e-mail (the right password ends the counting of the wrong ones).
     */
    public function clear(FormAttemptType $type, string $email) : void
    {
        $this->em
            ->createQueryBuilder()
            ->delete(FormAttemptEntity::class, '_attempt')
            ->where('_attempt.type = :type')
            ->setParameter('type', $type)
            ->andWhere('_attempt.email = :email')
            ->setParameter(
                'email',
                $this->limits
                    ->emailKey($email),
            )
            ->getQuery()
            ->execute();
    }

    public function isIpBlocked(FormAttemptType $type, string $ipAddress) : bool
    {
        return $this->isBlocked($type, '_attempt.ipAddress', $ipAddress);
    }

    public function isEmailBlocked(FormAttemptType $type, string $email) : bool
    {
        return $this->isBlocked($type, '_attempt.email', $this->limits->emailKey($email));
    }

    private function isBlocked(FormAttemptType $type, string $field, string $value) : bool
    {
        $since = $this->limits->windowStart($type, $this->clock->now());

        $count = $this->em
            ->getRepository(FormAttemptEntity::class)
            ->createQueryBuilder('_attempt')
            ->select('count(_attempt.id)')
            ->where('_attempt.type = :type')
            ->setParameter('type', $type)
            ->andWhere(
                $this->em
                    ->getExpressionBuilder()
                    ->eq($field, ':value'),
            )
            ->setParameter('value', $value)
            ->andWhere('_attempt.createdAt >= :since')
            ->setParameter('since', $since, Types::DATETIMETZ_IMMUTABLE)
            ->getQuery()
            ->getSingleScalarResult();

        return $this->limits->isBlocked($type, (int) $count);
    }
}
