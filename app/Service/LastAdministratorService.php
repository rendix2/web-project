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
     * To be asked with the user as he is now, before the change is written into the entity, INSIDE the transaction that writes the
     * change: the question is a read followed by a write, and two administrators who take each other away at the same moment would
     * both read "one other" (PostgreSQL reads committed rows) and both go on. The row of the role Admin is locked first and held until
     * the transaction ends, so the second one waits and counts again after the first has committed (`Concurrency/LastAdministratorCest`).
     */
    public function isLast(UserEntity $user) : bool
    {
        $names = [];

        foreach ($user->roles as $role) {
            $names[] = $role->name;
        }

        return $this->rule
            ->isLast(
                $this->rule->isAdministrator($names),
                $user->isActive,
                function () use ($user) : int {
                    $this->lockAdministrators();

                    $others = $this->em
                        ->getRepository(UserEntity::class)
                        ->createQueryBuilder('_user')
                        ->select('COUNT(_user.id)')
                        ->join('_user.roles', '_role')
                        ->where('_role.name = :admin')
                        ->andWhere('_user.isActive = :active')
                        ->andWhere('_user.id <> :id')
                        ->setParameter('admin', BuiltInRole::Admin->value)
                        ->setParameter('active', true)
                        ->setParameter('id', $user->id)
                        ->getQuery()
                        ->getSingleScalarResult();

                    return (int) $others;
                },
            );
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
