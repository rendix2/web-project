<?php declare(strict_types=1);

namespace App\Model\Repository;

use App\Model\Entity\UserEntity;
use Doctrine\ORM\EntityRepository;
use Nette\Utils\Strings;
use Ramsey\Uuid\Uuid;

/**
 * class UserRepository
 *
 * @package App\Model\Repository
 * @extends EntityRepository<UserEntity>
 */
class UserRepository extends EntityRepository
{
    public function findOneById(string $id) : ?UserEntity
    {
        return $this
            ->findOneBy(
                [
                    'id' => $id,
                ]
            );
    }

    /**
     * The uuid comes from an address: a text that is not one belongs to nobody (the column type would refuse to convert it, a 500).
     */
    public function findOneByUuid(string $uuid) : ?UserEntity
    {
        if (!Uuid::isValid($uuid)) {
            return null;
        }

        return $this
            ->findOneBy(
                [
                    'uuid' => $uuid,
                ]
            );
    }

    /**
     * `John@x.cz` and `john@x.cz` are one e-mail.
     */
    public function findOneByEmail(string $email) : ?UserEntity
    {
        /** @var ?UserEntity $user */
        $user = $this
            ->createQueryBuilder('u')
            ->where('LOWER(u.email) = :email')
            ->setParameter('email', Strings::lower(trim($email)))
            ->getQuery()
            ->getOneOrNullResult();

        return $user;
    }

    /**
     * `Admin` and `admin` are one account.
     */
    public function findOneByUsername(string $username) : ?UserEntity
    {
        /** @var ?UserEntity $user */
        $user = $this
            ->createQueryBuilder('u')
            ->where('LOWER(u.username) = :username')
            ->setParameter('username', Strings::lower($username))
            ->getQuery()
            ->getOneOrNullResult();

        return $user;
    }
}
