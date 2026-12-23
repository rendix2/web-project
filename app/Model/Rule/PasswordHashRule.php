<?php declare(strict_types=1);

namespace App\Model\Rule;

use Nette\Security\Passwords;

/**
 * What can be said about a password from its hashes alone: whether a text is one of them, and whether a hash is made with today's
 * settings. The only collaborator is `Nette\Security\Passwords` (a library class without dependencies), so it is tested without a container
 * or a user.
 */
class PasswordHashRule
{
    public function __construct(
        private readonly Passwords $passwords,
    )
    {
    }

    public function matches(#[\SensitiveParameter] string $plain, string $hash) : bool
    {
        return $this->passwords->verify($plain, $hash);
    }

    /**
     * Whether the text is the password of ANY of the hashes (the history of the passwords of a user).
     *
     * @param iterable<string> $hashes
     */
    public function matchesAny(#[\SensitiveParameter] string $plain, iterable $hashes) : bool
    {
        foreach ($hashes as $hash) {
            if ($this->passwords->verify($plain, $hash)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The new hash of the password when the stored one is made with outdated settings, `null` when it is up to date (nothing to store).
     */
    public function rehashed(#[\SensitiveParameter] string $plain, string $hash) : ?string
    {
        if (!$this->passwords->needsRehash($hash)) {
            return null;
        }

        return $this->passwords->hash($plain);
    }
}
