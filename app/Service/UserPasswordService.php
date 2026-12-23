<?php declare(strict_types=1);

namespace App\Service;

use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordEntity;
use App\Model\Rule\PasswordHashRule;
use Nette\Security\Passwords;
use Psr\Clock\ClockInterface;

/**
 * Puts a new password on a user: the hash, the row of the password history and the time of the change (the caller saves it and
 * decides what else follows - the facades of the password change and the password reset).
 *
 * @package App\Service
 */
class UserPasswordService
{
    public function __construct(
        private readonly Passwords $passwords,
        private readonly ClockInterface $clock,
        private readonly PasswordHashRule $hashes,
    )
    {
    }

    public function isCurrent(UserEntity $user, #[\SensitiveParameter] string $plain) : bool
    {
        return $this->hashes->matches($plain, $user->password);
    }

    public function wasUsedBefore(UserEntity $user, #[\SensitiveParameter] string $plain) : bool
    {
        $hashes = [];

        foreach ($user->passwords as $used) {
            $hashes[] = $used->password;
        }

        return $this->hashes->matchesAny($plain, $hashes);
    }

    /**
     * After a successful sign in: a hash made with weaker settings than today's is made again. Not a change of the password, so
     * neither the history nor the time of the change (the caller saves).
     */
    public function rehashIfNeeded(UserEntity $user, #[\SensitiveParameter] string $plain) : bool
    {
        $rehashed = $this->hashes->rehashed($plain, $user->password);

        if ($rehashed === null) {
            return false;
        }

        $user->password = $rehashed;

        return true;
    }

    public function apply(UserEntity $user, #[\SensitiveParameter] string $plain) : void
    {
        $hash = $this->passwords->hash($plain);

        $user->password = $hash;
        $user->updatedAt = $this->clock->now();

        $history = new UserPasswordEntity($this->clock->now());
        $history->user = $user;
        $history->password = $hash;

        $user->addUserPasswordEntity($history);
    }
}
