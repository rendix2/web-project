<?php declare(strict_types=1);

namespace App\Model\Facade;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\FormAttemptEntity;
use App\Model\Entity\MailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserLoginAttemptEntity;
use App\Model\Entity\UserPasswordRequestAttemptEntity;
use App\Model\Enum\AccountDeletionResult;
use App\Model\Rule\AccountDeletionRule;
use App\Service\LastAdministratorService;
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
        private readonly AccountDeletionRule $rule,
        private readonly LastAdministratorService $administrators,
    )
    {
    }

    /**
     * @throws DbalException
     */
    public function delete(UserEntity $user) : AccountDeletionResult
    {
        return $this->em
            ->wrapInTransaction(
                function () use ($user) : AccountDeletionResult {
                    // asked BEFORE anything is deleted, here and not in each caller (the own account, the list of the administration), and in
                    // the transaction that deletes: two administrators deleting each other must not both pass (Concurrency/LastAdministratorCest)
                    if ($this->administrators->isLast($user)) {
                        return AccountDeletionResult::LastAdministrator;
                    }

                    $history = [];

                    foreach ($user->emails as $email) {
                        $history[] = $email->email;
                    }

                    // an old address of the account may be the address of another one today: its mails and attempts are not ours
                    $emails = array_values(array_diff($this->rule->emailKeys($user->email, $history), $this->emailsOfOthers($user, $history)));
                    $username = $this->rule->usernameKey($user->username);

                    $this->em
                        ->createQueryBuilder()
                        ->delete(MailEntity::class, '_row')
                        ->where('LOWER(_row.emailTo) IN (:emails)')
                        ->setParameter('emails', $emails, ArrayParameterType::STRING)
                        ->getQuery()
                        ->execute();

                    $this->em
                        ->createQueryBuilder()
                        ->delete(FormAttemptEntity::class, '_row')
                        ->where('LOWER(_row.email) IN (:emails)')
                        ->setParameter('emails', $emails, ArrayParameterType::STRING)
                        ->getQuery()
                        ->execute();

                    $this->em
                        ->createQueryBuilder()
                        ->delete(UserPasswordRequestAttemptEntity::class, '_row')
                        ->where('LOWER(_row.email) IN (:emails)')
                        ->setParameter('emails', $emails, ArrayParameterType::STRING)
                        ->getQuery()
                        ->execute();

                    $this->em
                        ->createQueryBuilder()
                        ->delete(UserLoginAttemptEntity::class, '_row')
                        ->where('LOWER(_row.username) = :username')
                        ->setParameter('username', $username)
                        ->getQuery()
                        ->execute();

                    $this->em->remove($user);

                    return AccountDeletionResult::Deleted;
                }
            );
    }

    /**
     * The addresses of the history that are the current e-mail of another account, lower case.
     *
     * @param list<string> $history
     * @return list<string>
     */
    private function emailsOfOthers(UserEntity $user, array $history) : array
    {
        if ($history === []) {
            return [];
        }

        /** @var list<string> $emails */
        $emails = $this->em
            ->getRepository(UserEntity::class)
            ->createQueryBuilder('_user')
            ->select('LOWER(_user.email)')

            ->where('LOWER(_user.email) IN (:emails)')
            ->setParameter(
                'emails',
                $this->rule
                    ->emailKeys($user->email, $history),
                ArrayParameterType::STRING,
            )

            ->andWhere('_user.id <> :id')
            ->setParameter('id', $user->id)

            ->getQuery()
            ->getSingleColumnResult();

        return $emails;
    }
}
