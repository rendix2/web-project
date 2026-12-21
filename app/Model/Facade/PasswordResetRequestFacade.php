<?php declare(strict_types=1);

namespace App\Model\Facade;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordRequestEntity;
use App\Model\Enum\MailType;
use App\Model\Enum\PasswordResetRequestResult;
use App\Service\LinkTokenService;
use App\Service\MailLogService;
use App\Service\PasswordResetMailService;
use App\Service\UserPasswordRequestAttemptCheckService;
use Doctrine\DBAL\Exception as DbalException;
use Psr\Clock\ClockInterface;
use Throwable;
use Tracy\ILogger;

/**
 * The use-case "somebody asks for a link of the forgotten password": the limits, the account, a new request (the old ones end), the mail.
 *
 * The answer must not tell whether the address has an account (enumeration): an unknown address and a blocked requester end exactly like a
 * sent link. Never add a result for "address not found".
 *
 * @package App\Model\Facade
 */
class PasswordResetRequestFacade
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly UserPasswordRequestAttemptCheckService $attempts,
        private readonly LinkTokenService $linkTokens,
        private readonly PasswordResetMailService $mail,
        private readonly MailLogService $mailLog,
        private readonly ILogger $logger,
        private readonly ClockInterface $clock,
    )
    {
    }

    public function request(string $email, string $ipAddress) : PasswordResetRequestResult
    {
        if ($this->attempts->isIpBlocked($ipAddress) || $this->attempts->isEmailBlocked($email)) {
            return PasswordResetRequestResult::Handled;
        }

        $this->attempts->logAttempt($email, $ipAddress);

        $userEntity = $this->em->getRepository(UserEntity::class)->findOneByEmail($email);

        if ($userEntity === null) {
            return PasswordResetRequestResult::Handled;
        }

        $forgetKey = $this->linkTokens->generate();

        try {
            // the old requests and the new one in one transaction: a failed save must not leave the user without a valid link
            $this->em
                ->wrapInTransaction(
                    function () use ($userEntity, $forgetKey) : void {
                        // deleted NOW, not by remove(): a flush inserts before it deletes and the table allows one request per user
                        $this->em
                            ->createQueryBuilder()
                            ->delete(UserPasswordRequestEntity::class, '_request')
                            ->where('_request.user = :user')
                            ->setParameter('user', $userEntity)
                            ->getQuery()
                            ->execute();
                        // the identity map still holds the deleted rows
                        $userEntity->passwordRequests->clear();

                        $request = new UserPasswordRequestEntity($this->clock->now());
                        $request->user = $userEntity;
                        $request->forgetKeyHash = $this->linkTokens->hash($forgetKey);

                        $userEntity->addUserPasswordRequestEntity($request);
                        $this->em->persist($userEntity);
                    }
                );
        } catch (DbalException $exception) {
            // never mail a link to a request that was not saved: it would always be "invalid"
            $this->logger->log($exception, ILogger::EXCEPTION);

            return PasswordResetRequestResult::Failed;
        }

        try {
            $subject = $this->mail->send($userEntity, $forgetKey);
        } catch (Throwable $exception) {
            $this->logger->log($exception, ILogger::EXCEPTION);

            return PasswordResetRequestResult::Failed;
        }

        try {
            $this->mailLog->log($userEntity->email, MailType::PasswordReset, $subject);
            $this->em->flush();
        } catch (Throwable $exception) {
            // the mail has gone, only its line in the log is missing: nothing the visitor has to be told
            $this->logger->log($exception, ILogger::EXCEPTION);
        }

        return PasswordResetRequestResult::Handled;
    }
}
