<?php declare(strict_types=1);

namespace App\Core\Translation;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserEntity;
use Contributte\Translation\LocalesResolvers\ResolverInterface;
use Contributte\Translation\Translator;
use Nette\Security\User;

/**
 * The language of the interface of a signed in user: the language of his settings (users.language, Web:User:Edit), read from the database
 * (not from the identity in the session: a change of the setting applies at the next request). The language in the address (`?locale=`) is
 * asked first (the Router resolver, `config/ext/translation.neon`), a guest gets the default locale. One query per request.
 * (From bb; the ORDER of the resolvers is the decision of the user 2026-12-23: the address, the user, the default.)
 */
class UserLocaleResolver implements ResolverInterface
{
    public function __construct(
        private readonly User $user,
        private readonly EntityManagerDecorator $em,
    )
    {
    }

    public function resolve(Translator $translator) : ?string
    {
        if (!$this->user->isLoggedIn()) {
            return null;
        }

        $row = $this->em
            ->getRepository(UserEntity::class)
            ->createQueryBuilder('_u')
            ->select('_l.locale')
            ->join('_u.language', '_l')
            ->where('_u.id = :id')
            ->setParameter(
                'id',
                $this->user
                    ->getId(),
            )
            ->getQuery()
            ->getOneOrNullResult();

        if (!is_array($row) || !is_string($row['locale'] ?? null)) {
            return null;
        }

        return $row['locale'];
    }
}
