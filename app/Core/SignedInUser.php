<?php declare(strict_types=1);

namespace App\Core;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserEntity;
use Nette\Application\BadRequestException;
use Nette\Security\User;

/**
 * Who is signed in, typed. `Nette\Security\User::getId()` is mixed; this is the one place that turns it into `?int` (the identity
 * gets the id of the entity, IdentityFactory).
 */
class SignedInUser
{
    public function __construct(
        private readonly User                   $user,
        private readonly EntityManagerDecorator $em,
    )
    {
    }

    /**
     * @return int|null null = nobody is signed in
     */
    public function id() : ?int
    {
        if (!$this->user->isLoggedIn()) {
            return null;
        }

        $id = $this->user->getId();

        return is_int($id) ? $id : null;
    }

    public function find() : ?UserEntity
    {
        $id = $this->id();

        return $id === null ? null : $this->em->getRepository(UserEntity::class)->find($id);
    }

    /**
     * For a page that has no meaning without the user.
     *
     * @throws BadRequestException 404
     */
    public function get() : UserEntity
    {
        return $this->find() ?? throw new BadRequestException('user not found');
    }
}
