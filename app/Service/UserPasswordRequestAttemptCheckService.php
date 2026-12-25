<?php declare(strict_types=1);

namespace App\Service;

use App\Database\AttemptLock;
use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserPasswordRequestAttemptEntity;
use App\Model\Rule\IpAddressRule;
use App\Model\Rule\PasswordRequestAttemptRule;
use Doctrine\DBAL\Types\Types;
use InvalidArgumentException;
use Psr\Clock\ClockInterface;

/**
 * class UserPasswordRequestAttemptCheckService
 *
 * Rate limiting žádostí o obnovu hesla - stejný princip jako UserLoginAttemptCheckService
 * u loginu (app/UI/Web/User/Login/), ale s vlastní tabulkou/limity (žádost o heslo se
 * nemá počítat do login pokusů a naopak - jsou to nezávislá rizika: login throttling brání
 * uhodnutí hesla, tohle brání spamování cizí schránky odkazy na obnovu hesla).
 *
 * @package App\Service
 */
class UserPasswordRequestAttemptCheckService
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly ClockInterface $clock,
        private readonly PasswordRequestAttemptRule $limits,
        private readonly IpAddressRule $ips,
        private readonly AttemptLock $lock,
    )
    {
    }

    public function logAttempt(string $email, string $ipAddress) : void
    {
        if (!$this->ips->isValid($ipAddress)) {
            throw new InvalidArgumentException("Neplatná IP adresa: $ipAddress");
        }

        $userPasswordRequestAttemptEntity = new UserPasswordRequestAttemptEntity($this->clock->now());
        $userPasswordRequestAttemptEntity->email = $this->limits->emailKey($email);
        $userPasswordRequestAttemptEntity->ipAddress = $ipAddress;

        $this->em->persist($userPasswordRequestAttemptEntity);
        $this->em->flush();
    }

    /**
     * Whether the request may be made; if so it is counted in the same step, so two at once do not both take the last one.
     */
    public function claim(string $email, string $ipAddress) : bool
    {
        $keys = [
            'reset:ip:' . $ipAddress,
            'reset:email:' . $this->limits->emailKey($email),
        ];

        return $this->lock
            ->synchronized(
                $keys,
                function () use ($email, $ipAddress) : bool {
                    if ($this->isIpBlocked($ipAddress) || $this->isEmailBlocked($email)) {
                        return false;
                    }

                    $this->logAttempt($email, $ipAddress);

                    return true;
                },
            );
    }

    public function isIpBlocked(string $ipAddress) : bool
    {
        if (!$this->ips->isValid($ipAddress)) {
            throw new InvalidArgumentException("Neplatná IP adresa: $ipAddress");
        }

        $since = $this->limits->windowStart($this->clock->now());

        $count = $this->em
            ->getRepository(UserPasswordRequestAttemptEntity::class)
            ->createQueryBuilder('_attempt')

            ->select('count(_attempt.id)')

            ->where('_attempt.ipAddress = :ipAddress')
            ->setParameter('ipAddress', $ipAddress)

            ->andWhere('_attempt.createdAt >= :since')
            ->setParameter('since', $since, Types::DATETIMETZ_IMMUTABLE)

            ->getQuery()
            ->getSingleScalarResult();

        return $this->limits->isBlocked((int) $count);
    }

    public function isEmailBlocked(string $email) : bool
    {
        $since = $this->limits->windowStart($this->clock->now());

        $count = $this->em
            ->getRepository(UserPasswordRequestAttemptEntity::class)
            ->createQueryBuilder('_attempt')

            ->select('count(_attempt.id)')

            ->where('LOWER(_attempt.email) = :email')
            ->setParameter(
                'email',
                $this->limits
                    ->emailKey($email),
            )

            ->andWhere('_attempt.createdAt >= :since')
            ->setParameter('since', $since, Types::DATETIMETZ_IMMUTABLE)

            ->getQuery()
            ->getSingleScalarResult();

        return $this->limits->isBlocked((int) $count);
    }
}
