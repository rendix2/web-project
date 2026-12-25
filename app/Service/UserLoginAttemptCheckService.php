<?php declare(strict_types=1);

namespace App\Service;

use App\Database\AttemptLock;
use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserLoginAttemptEntity;
use App\Model\Enum\LoginVerdict;
use App\Model\Rule\IpAddressRule;
use App\Model\Rule\LoginAttemptRule;
use App\Model\Rule\LoginRule;
use Doctrine\DBAL\Types\Types;
use InvalidArgumentException;
use Psr\Clock\ClockInterface;

class UserLoginAttemptCheckService
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly GeoIpService           $geoIpService,
        private readonly BrowserNameService     $browserName,
        private readonly ClockInterface $clock,
        private readonly LoginAttemptRule $limits,
        private readonly IpAddressRule $ips,
        private readonly AttemptLock $lock,
        private readonly LoginRule $loginRule,
    )
    {
    }

    public function logAttempt(string $username, string $ipAddress) : void
    {
        $this->describe($this->record($username, $ipAddress));
    }

    /**
     * Counts the attempt BEFORE the password is verified, in one step with the question whether it may be made: of two requests
     * at once only one gets the last attempt. The row of an attempt that turns out not to count goes by release() or
     * clearAttempts().
     */
    public function claim(string $username, string $ipAddress) : UserLoginAttemptEntity|LoginVerdict
    {
        $keys = [
            'login:ip:' . $ipAddress,
            'login:name:' . $this->limits->usernameKey($username),
        ];

        return $this->lock
            ->synchronized(
                $keys,
                function () use ($username, $ipAddress) : UserLoginAttemptEntity|LoginVerdict {
                    $blocked = $this->loginRule
                        ->blockedBy($this->isIpBlocked($ipAddress), fn () : bool => $this->isUserNameBlocked($username));

                    return $blocked ?? $this->record($username, $ipAddress);
                },
            );
    }

    /**
     * Where the failed attempt came from: asked outside the lock, it is an HTTP call.
     */
    public function describe(UserLoginAttemptEntity $attempt) : void
    {
        $attempt->countryCode = $this->geoIpService->getInfo($attempt->ipAddress)['country'];

        $this->em->flush();
    }

    public function release(UserLoginAttemptEntity $attempt) : void
    {
        $this->em->remove($attempt);
        $this->em->flush();
    }

    public function isIpBlocked(string $ipAddress) : bool
    {
        $since = $this->limits->windowStart($this->clock->now());

        if (!$this->ips->isValid($ipAddress)) {
            throw new InvalidArgumentException("Neplatná IP adresa: $ipAddress");
        }

        $count = $this->em
            ->getRepository(UserLoginAttemptEntity::class)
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

    public function isUserNameBlocked(string $username) : bool
    {
        $since = $this->limits->windowStart($this->clock->now());

        $count = $this->em
            ->getRepository(UserLoginAttemptEntity::class)
            ->createQueryBuilder('_attempt')

            ->select('count(_attempt.id)')

            ->where('LOWER(_attempt.username) = :username')
            ->setParameter(
                'username',
                $this->limits
                    ->usernameKey($username),
            )

            ->andWhere('_attempt.createdAt >= :since')
            ->setParameter('since', $since, Types::DATETIMETZ_IMMUTABLE)

            ->getQuery()
            ->getSingleScalarResult();

        return $this->limits->isBlocked((int) $count);
    }

    /**
     * A successful login clears the attempts of THAT USERNAME. Never those of the IP: whoever owns any account would reset the limit
     * of his IP between the guesses of the passwords of the others (password spraying).
     */
    public function clearAttempts(string $username) : void
    {
        $this->em
            ->createQueryBuilder()
            ->delete(UserLoginAttemptEntity::class, 'a')

            ->where('LOWER(a.username) = :username')
            ->setParameter(
                'username',
                $this->limits
                    ->usernameKey($username),
            )

            ->getQuery()
            ->execute();
    }

    private function record(string $username, string $ipAddress) : UserLoginAttemptEntity
    {
        if (!$this->ips->isValid($ipAddress)) {
            throw new InvalidArgumentException("Neplatná IP adresa: $ipAddress");
        }

        $attempt = new UserLoginAttemptEntity($this->clock->now());
        $attempt->username = $this->limits->usernameKey($username);
        $attempt->ipAddress = $ipAddress;
        $attempt->userAgent = $this->browserName->current();

        // saved by the flush of the caller: the end of the transaction of claim(), describe() of logAttempt()
        $this->em->persist($attempt);

        return $attempt;
    }
}
