<?php declare(strict_types=1);

namespace App\Service;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\BuiltInRole;
use App\Model\Rule\LastAdministratorRule;
use Doctrine\DBAL\LockMode;

/**
 * The last active administrator stays one: without him nobody can administer the application. Asked before an account is deleted
 * or deactivated and before the role Admin is taken from it (the role itself cannot be deleted or renamed).
 *
 * @package App\Service
 */
class LastAdministratorService
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly LastAdministratorRule $rule,
    )
    {
    }

    /**
     * To be asked before the change is written, INSIDE the transaction that writes the
     * change: the question is a read followed by a write, and two administrators who take each other away at the same moment would
     * both read "one other" (PostgreSQL reads committed rows) and both go on. The row of the role Admin is locked first and held until
     * the transaction ends, so the second one waits and counts again after the first has committed (`Concurrency/LastAdministratorCest`).
     */
    public function isLast(UserEntity $user) : bool
    {
        // the lock first: what is read after it is what the other transaction has committed
        $this->lockAdministrators();

        // the database, not the entity: it was loaded before the lock and another request may have changed the account since
        $isActiveAdministrator = $this->countActiveAdministrators($user, true) > 0;

        return $this->rule
            ->isLast(
                $isActiveAdministrator,
                $isActiveAdministrator,
                fn () : int => $this->countActiveAdministrators($user, false),
            );
    }

    /**
     * The active administrators: of this account only ($itself), or all the other ones.
     */
    private function countActiveAdministrators(UserEntity $user, bool $itself) : int
    {
        $query = $this->em
            ->getRepository(UserEntity::class)
            ->createQueryBuilder('_user')
            ->select('COUNT(_user.id)')
            ->join('_user.roles', '_role')
            ->where('_role.name = :admin')
            ->setParameter('admin', BuiltInRole::Admin->value)
            ->andWhere('_user.isActive = :active')
            ->setParameter('active', true);

        $condition = $itself ? '_user.id = :id' : '_user.id <> :id';
        $query->andWhere($condition)
            ->setParameter('id', $user->id);

        return (int) $query->getQuery()->getSingleScalarResult();
    }

    /**
     * ONE row for every question about the administrators (the role Admin cannot be deleted or renamed, so it is always there): a
     * transaction asks and writes while it holds it, the next one waits for the end of the transaction before it counts. The count
     * is a statement of its own after the lock, so it reads what the first transaction has committed.
     */
    private function lockAdministrators() : void
    {
        $this->em
            ->getRepository(RoleEntity::class)
            ->createQueryBuilder('_role')
            ->select('_role.id')
            ->where('_role.name = :admin')
            ->setParameter('admin', BuiltInRole::Admin->value)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getResult();
    }
}
