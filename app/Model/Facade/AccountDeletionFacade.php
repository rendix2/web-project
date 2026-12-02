<?php declare(strict_types=1);

namespace App\Model\Facade;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\FormAttemptEntity;
use App\Model\Entity\MailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserLoginAttemptEntity;
use App\Model\Entity\UserPasswordRequestAttemptEntity;
use App\Model\Enum\BuiltInRole;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Exception as DbalException;

/**
 * The use-case "a user deletes his own account": the account with everything that hangs on it (the database cascades) and the
 * records that only name him by e-mail or username (sent mails, attempts).
 *
 * @package App\Model\Facade
 */
class AccountDeletionFacade
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
    )
    {
    }

    /**
     * The last active administrator stays: without one nobody can administer the application.
     */
    public function isLastAdministrator(UserEntity $user) : bool
    {
        $isAdministrator = false;

        foreach ($user->roles as $role) {
            $isAdministrator = $isAdministrator || $role->name === BuiltInRole::Admin->value;
        }

        if (!$isAdministrator) {
            return false;
        }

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

        return (int) $others === 0;
    }

    /**
     * @throws DbalException
     */
    public function delete(UserEntity $user) : void
    {
        $emails = [mb_strtolower($user->email)];

        foreach ($user->emails as $email) {
            $emails[] = mb_strtolower($email->email);
        }

        $username = mb_strtolower($user->username);

        $this->em->wrapInTransaction(
            function () use ($user, $emails, $username) : void {
                $this->em->createQueryBuilder()
                    ->delete(MailEntity::class, '_row')
                    ->where('LOWER(_row.emailTo) IN (:emails)')
                    ->setParameter('emails', $emails, ArrayParameterType::STRING)
                    ->getQuery()
                    ->execute();

                $this->em->createQueryBuilder()
                    ->delete(FormAttemptEntity::class, '_row')
                    ->where('LOWER(_row.email) IN (:emails)')
                    ->setParameter('emails', $emails, ArrayParameterType::STRING)
                    ->getQuery()
                    ->execute();

                $this->em->createQueryBuilder()
                    ->delete(UserPasswordRequestAttemptEntity::class, '_row')
                    ->where('LOWER(_row.email) IN (:emails)')
                    ->setParameter('emails', $emails, ArrayParameterType::STRING)
                    ->getQuery()
                    ->execute();

                $this->em->createQueryBuilder()
                    ->delete(UserLoginAttemptEntity::class, '_row')
                    ->where('LOWER(_row.username) = :username')
                    ->setParameter('username', $username)
                    ->getQuery()
                    ->execute();

                $this->em->remove($user);
            }
        );
    }
}
