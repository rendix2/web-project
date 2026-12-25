<?php declare(strict_types=1);

namespace App\Core;

use App\Model\Entity\UserEntity;
use Nette\Security\IIdentity;
use Nette\Security\SimpleIdentity;

/**
 * The identity of a signed in user, kept in the session. It remembers a fingerprint of the password: when the password changes
 * (by the user on another device, by the password reset or by an administrator), the fingerprint no longer fits and the session
 * ends at its next request (AutoLoginService). Derived from the stored hash, so no way of changing a password can forget it.
 */
class IdentityFactory
{
    public const string FINGERPRINT = 'passwordFingerprint';

    public const string SESSION_KEY = 'sessionKey';

    /** the id of the "stay logged in" record this session belongs to */
    public const string DEVICE = 'autoLoginId';

    public function create(UserEntity $user, ?int $deviceId = null) : SimpleIdentity
    {
        return new SimpleIdentity(
            $user->id,
            $this->roles($user),
            [
                'username' => $user->username,
                self::FINGERPRINT => $this->fingerprint($user),
                self::DEVICE => $deviceId,
                self::SESSION_KEY => $this->sessionKeyOf($user),
            ],
        );
    }

    /**
     * Whether the password is still the one the user signed in with.
     */
    public function isCurrent(IIdentity $identity, UserEntity $user) : bool
    {
        $fingerprint = $identity->getData()[self::FINGERPRINT] ?? null;

        return is_string($fingerprint) && hash_equals($this->fingerprint($user), $fingerprint);
    }

    /**
     * Whether the sessions of the user were not ended since this one started ("sign out the others").
     */
    public function hasCurrentSessionKey(IIdentity $identity, UserEntity $user) : bool
    {
        $key = $identity->getData()[self::SESSION_KEY] ?? null;

        return is_string($key) && hash_equals($this->sessionKeyOf($user), $key);
    }

    /**
     * The signed in user changed their own password or signed the others out here: this session goes on.
     */
    public function refresh(IIdentity $identity, UserEntity $user) : void
    {
        if ($identity instanceof SimpleIdentity) {
            // the documented way to change the data of an identity (the same object is kept in the session)
            $identity->passwordFingerprint = $this->fingerprint($user);
            $identity->sessionKey = $this->sessionKeyOf($user);
        }
    }

    /**
     * Ties the session of the identity to a "stay logged in" record (null = to none): without the record it ends.
     */
    public function bindDevice(IIdentity $identity, ?int $deviceId) : void
    {
        if ($identity instanceof SimpleIdentity) {
            $identity->autoLoginId = $deviceId;
        }
    }

    /**
     * @return list<string> the names of the current roles of the user
     */
    private function roles(UserEntity $user) : array
    {
        $roles = [];

        foreach ($user->roles as $role) {
            $roles[] = $role->name;
        }

        return $roles;
    }

    private function sessionKeyOf(UserEntity $user) : string
    {
        return hash('sha256', $user->sessionKey);
    }

    private function fingerprint(UserEntity $user) : string
    {
        return hash('sha256', $user->password);
    }
}
