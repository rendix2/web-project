<?php declare(strict_types=1);

namespace App\Core;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\AutoLoginTokenVerdict;
use App\Model\Enum\LinkState;
use App\Model\Rule\AutoLoginTokenRule;
use App\Model\Rule\ExpiryRule;
use App\Model\Rule\LinkStateRule;
use Doctrine\DBAL\Types\Types;
use Nette\Utils\Random;
use Psr\Clock\ClockInterface;
use Tracy\ILogger;

/**
 * The "stay logged in" tokens. The cookie holds "series:token", both random, the database only their SHA-256 hashes: somebody who
 * reads the table cannot log in with what he finds there. The token is replaced at every use (rotate()); an older token of a series
 * that comes back means a copied cookie, the record is ended. Lifetimes and the grace of a replaced token: AutoLoginTokenRule.
 */
class AutoLoginTokenService
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly ClockInterface $clock,
        private readonly ExpiryRule $expiry,
        private readonly LinkStateRule $linkStates,
        private readonly AutoLoginTokenRule $tokens,
        private readonly ILogger $logger,
    )
    {
    }

    /**
     * A new record for the user; the caller sets the cookie to the returned value.
     */
    public function issue(UserEntity $user, string $ipAddress, ?string $countryCode, ?string $userAgent) : string
    {
        $series = $this->generate();
        $token = $this->generate();
        $now = $this->clock->now();

        $entity = new UserAutoLoginEntity($now);
        $entity->user = $user;
        $entity->seriesHash = $this->hash($series);
        $entity->tokenHash = $this->hash($token);
        $entity->validUntil = $this->tokens->validUntil($now, $now);
        $entity->ipAddress = $ipAddress;
        $entity->countryCode = $countryCode;
        $entity->userAgent = $userAgent;

        $this->em->persist($entity);
        $this->em->flush();

        return $series . ':' . $token;
    }

    /**
     * The valid record of the cookie, null without one; an expired record and one of a copied cookie are deleted.
     */
    public function find(#[\SensitiveParameter] string $cookie) : ?UserAutoLoginEntity
    {
        $parts = explode(':', $cookie);

        if (count($parts) !== 2) {
            return null;
        }

        [$series, $token] = $parts;
        $entity = $this->em
            ->getRepository(UserAutoLoginEntity::class)
            ->findOneBy(['seriesHash' => $this->hash($series)]);
        $expired = $entity !== null && $this->expiry->isExpired($entity->validUntil, $this->clock->now());
        $state = $this->linkStates->stateOf($entity !== null, $expired);

        if ($entity === null || $state !== LinkState::Valid) {
            if ($entity !== null) {
                $this->revokeRecord($entity->id);
            }

            return null;
        }

        $hash = $this->hash($token);
        $verdict = $this->tokens
            ->verdict(
                hash_equals($entity->tokenHash, $hash),
                $entity->previousTokenHash !== null && hash_equals($entity->previousTokenHash, $hash),
                $entity->rotatedAt,
                $this->clock->now(),
            );

        if ($verdict === AutoLoginTokenVerdict::Stolen) {
            $message = 'Stay logged in: an old token came back, the record ' . $entity->id . ' of the user ' . $entity->user->id . ' was ended.';
            $this->logger->log($message, ILogger::WARNING);
            $this->revokeRecord($entity->id);

            return null;
        }

        return $entity;
    }

    /**
     * Replaces the token of the record and moves its validity; returns the new cookie. Null when the cookie keeps what it has:
     * its token was replaced a moment ago, or another request replaces it right now (one UPDATE decides).
     */
    public function rotate(UserAutoLoginEntity $entity, #[\SensitiveParameter] string $cookie) : ?string
    {
        $parts = explode(':', $cookie);

        if (count($parts) !== 2) {
            return null;
        }

        [$series, $old] = $parts;
        $token = $this->generate();
        $now = $this->clock->now();

        $replaced = $this->em
            ->createQueryBuilder()
            ->update(UserAutoLoginEntity::class, '_autoLogin')
            ->set('_autoLogin.tokenHash', ':hash')
            ->set('_autoLogin.previousTokenHash', ':old')
            ->set('_autoLogin.rotatedAt', ':now')
            ->set('_autoLogin.updatedAt', ':now')
            ->set('_autoLogin.validUntil', ':validUntil')
            ->where('_autoLogin.id = :id')
            ->andWhere('_autoLogin.tokenHash = :old')
            ->setParameter('hash', $this->hash($token))
            ->setParameter('old', $this->hash($old))
            ->setParameter('now', $now, Types::DATETIMETZ_IMMUTABLE)
            ->setParameter(
                'validUntil',
                $this->tokens
                    ->validUntil($entity->createdAt, $now),
                Types::DATETIMETZ_IMMUTABLE,
            )
            ->setParameter('id', $entity->id)
            ->getQuery()
            ->execute();

        // the UPDATE went past the identity map
        $this->em->refresh($entity);

        return $replaced === 1 ? $series . ':' . $token : null;
    }

    public function revoke(#[\SensitiveParameter] string $cookie) : void
    {
        $this->em
            ->createQueryBuilder()
            ->delete(UserAutoLoginEntity::class, '_autoLogin')
            ->where('_autoLogin.seriesHash = :hash')
            ->setParameter('hash', $this->hash(explode(':', $cookie)[0]))
            ->getQuery()
            ->execute();
    }

    public function revokeRecord(int $id) : void
    {
        $this->em
            ->createQueryBuilder()
            ->delete(UserAutoLoginEntity::class, '_autoLogin')
            ->where('_autoLogin.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->execute();
    }

    public function revokeAll(UserEntity $user) : void
    {
        $this->em
            ->createQueryBuilder()
            ->delete(UserAutoLoginEntity::class, '_autoLogin')
            ->where('_autoLogin.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->execute();
        // the identity map still holds the removed rows
        $user->autoLogins->clear();
    }

    private function hash(#[\SensitiveParameter] string $token) : string
    {
        return hash('sha256', $token);
    }

    private function generate() : string
    {
        return Random::generate(64, '0-9a-f');
    }
}
