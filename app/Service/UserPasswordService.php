<?php declare(strict_types=1);

namespace App\Service;

use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordEntity;
use DateTimeImmutable;
use Nette\Security\Passwords;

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
    )
    {
    }

    public function isCurrent(UserEntity $user, string $plain) : bool
    {
        return $this->passwords->verify($plain, $user->password);
    }

    public function wasUsedBefore(UserEntity $user, string $plain) : bool
    {
        foreach ($user->passwords as $used) {
            if ($this->passwords->verify($plain, $used->password)) {
                return true;
            }
        }

        return false;
    }

    /**
     * After a successful sign in: a hash made with weaker settings than today's is made again. Not a change of the password, so
     * neither the history nor the time of the change (the caller saves).
     */
    public function rehashIfNeeded(UserEntity $user, string $plain) : bool
    {
        if (!$this->passwords->needsRehash($user->password)) {
            return false;
        }

        $user->password = $this->passwords->hash($plain);

        return true;
    }

    public function apply(UserEntity $user, string $plain) : void
    {
        $hash = $this->passwords->hash($plain);

        $user->password = $hash;
        $user->updatedAt = new DateTimeImmutable();

        $history = new UserPasswordEntity();
        $history->user = $user;
        $history->password = $hash;

        $user->addUserPasswordEntity($history);
    }
}
