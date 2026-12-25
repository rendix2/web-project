<?php declare(strict_types=1);

namespace App\Service;

use App\Core\MailTemplateDirectories;
use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserEmailChangeRequestEntity;
use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\EmailChangeVerdict;
use App\Model\Enum\MailType;
use App\Model\Rule\EmailChangeRule;
use App\Model\Rule\ExpiryRule;
use App\Model\Rule\RecordIdRule;
use Contributte\Mailing\IMailBuilderFactory;
use Doctrine\DBAL\LockMode;
use Exception;
use Nette\Localization\Translator;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Throwable;
use Tracy\ILogger;

/**
 * Changing the e-mail of an account in two steps. request(): nothing is changed, the NEW address gets a link (the token is stored
 * only as its hash, valid 24 hours, one pending request per user) and the OLD address gets a warning. confirm(): the link of the new
 * address saves it, the old address is told. So the password reset of an account can never be redirected to a mailbox its owner does
 * not control, even by somebody who holds his session or his password.
 */
class UserEmailChangeService
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly IMailBuilderFactory    $mailBuilderFactory,
        private readonly Translator             $translator,
        private readonly MailTemplateDirectories $mailTemplates,
        private readonly LinkTokenService        $linkTokens,
        private readonly PendingRequestsService  $pendingRequests,
        private readonly MailLogService          $mailLog,
        private readonly RecordIdRule $recordIdRule,
        private readonly ClockInterface $clock,
        private readonly ExpiryRule $expiry,
        private readonly EmailChangeRule $emailRule,
        private readonly ILogger $logger,
    )
    {
    }

    /**
     * @throws Throwable the mail could not be sent (the request is removed again)
     */
    public function request(UserEntity $user, string $newEmail) : void
    {
        $newEmail = $this->emailRule->normalize($newEmail);

        $token = $this->linkTokens->generate();
        $cancelToken = $this->linkTokens->generate();

        $request = new UserEmailChangeRequestEntity($this->clock->now());
        $request->user = $user;
        $request->newEmail = $newEmail;
        $request->tokenHash = $this->linkTokens->hash($token);
        $request->cancelTokenHash = $this->linkTokens->hash($cancelToken);

        // saved BEFORE the mails and under the lock of the user (as a change of the password takes it): either the change comes
        // later and ends this request, or it has happened and nothing is saved
        $this->em
            ->wrapInTransaction(
                function () use ($user, $request) : void {
                    $checkedWith = $user->password;
                    $this->em->refresh($user, LockMode::PESSIMISTIC_WRITE);

                    if ($user->password !== $checkedWith) {
                        throw new EmailChangeException('The password changed while the request was being made.');
                    }

                    $this->em
                        ->createQueryBuilder()
                        ->delete(UserEmailChangeRequestEntity::class, '_request')
                        ->where('_request.user = :user')
                        ->setParameter('user', $user)
                        ->getQuery()
                        ->execute();

                    $this->em->persist($request);
                }
            );

        try {
            $this->send(
                $newEmail,
                $user,
                MailType::EmailChangeConfirm,
                'confirm',
                [
                    'userEntity' => $user,
                    'token' => $token,
                    'newEmail' => $newEmail,
                ],
            );
            $this->send(
                $user->email,
                $user,
                MailType::EmailChangeRequested,
                'requested',
                [
                    'userEntity' => $user,
                    'newEmail' => $newEmail,
                    'cancelToken' => $cancelToken,
                ]
            );
        } catch (Throwable $exception) {
            $this->em->remove($request);
            $this->em->flush();

            throw $exception;
        }
    }

    /**
     * @throws EmailChangeException
     */
    public function confirm(string $userId, #[\SensitiveParameter] string $token) : UserEntity
    {
        $id = $this->recordIdRule->parse($userId);
        $request = null;

        if ($id !== null && $this->emailRule->tokenHasTheRightShape($token)) {
            /** @var ?UserEmailChangeRequestEntity $request */
            $request = $this->em
                ->getRepository(UserEmailChangeRequestEntity::class)
                ->createQueryBuilder('_request')
                ->where('_request.user = :user')
                ->setParameter('user', $id)
                ->andWhere('_request.tokenHash = :hash')
                ->setParameter(
                    'hash',
                    $this->linkTokens
                        ->hash($token),
                )
                ->getQuery()
                ->getOneOrNullResult();
        }

        $expired = $request !== null && $this->expiry->isExpired($request->validUntil, $this->clock->now());
        $verdict = $this->emailRule
            ->verdict(
                $request !== null,
                $expired,
                function () use ($request) : bool {
                    return $request !== null && $this->isTakenByAnother($request->user, $request->newEmail);
                },
            );

        if ($request === null || $verdict !== EmailChangeVerdict::Confirmed) {
            if ($request !== null) {
                // an expired link and one for an address that is taken now are used up
                $this->em->remove($request);
                $this->em->flush();
            }

            throw new EmailChangeException((string) $verdict->reason());
        }

        $user = $request->user;
        $newEmail = $request->newEmail;

        $oldEmail = $user->email;

        $user->changeEmail($newEmail, $this->clock->now());
        $user->updatedAt = $this->clock->now();

        // the change is saved BEFORE the mails (a notice that cannot be sent must not undo it); revoke() ends every waiting link of the
        // account, this request and a forgotten password link that waits in the old mailbox included
        $this->em->flush();
        $this->pendingRequests->revoke($user);

        try {
            $this->send(
                $oldEmail,
                $user,
                MailType::EmailChanged,
                'changed',
                [
                    'userEntity' => $user,
                    'newEmail' => $newEmail,
                ],
            );
        } catch (Throwable $exception) {
            // the e-mail IS changed, only the notice failed
            $this->logger->log($exception, ILogger::EXCEPTION);
        }

        return $user;
    }

    /**
     * An administrator has changed the e-mail: the old address is told. Never throws, the e-mail IS changed.
     */
    public function tellAboutChangeByAdministrator(UserEntity $user, string $oldEmail) : void
    {
        try {
            $this->send(
                $oldEmail,
                $user,
                MailType::EmailChanged,
                'changedByAdmin',
                [
                    'userEntity' => $user,
                    'newEmail' => $user->email,
                ],
            );
        } catch (Throwable $exception) {
            $this->logger->log($exception, ILogger::EXCEPTION);
        }
    }

    /**
     * The link "it was not me" of the warning sent to the current address; false = no such waiting request.
     */
    public function cancel(string $userId, #[\SensitiveParameter] string $cancelToken) : bool
    {
        $id = $this->recordIdRule->parse($userId);
        $request = null;

        if ($id !== null) {
            /** @var ?UserEmailChangeRequestEntity $request */
            $request = $this->em
                ->getRepository(UserEmailChangeRequestEntity::class)
                ->createQueryBuilder('_request')
                ->where('_request.user = :user')
                ->setParameter('user', $id)
                ->andWhere('_request.cancelTokenHash = :hash')
                ->setParameter(
                    'hash',
                    $this->linkTokens
                        ->hash($cancelToken),
                )
                ->getQuery()
                ->getOneOrNullResult();
        }

        if ($request === null) {
            return false;
        }

        $this->em->remove($request);
        $this->em->flush();

        return true;
    }

    private function isTakenByAnother(UserEntity $user, string $email) : bool
    {
        $count = (int) $this->em
            ->getRepository(UserEntity::class)
            ->createQueryBuilder('_user')
            ->select('COUNT(_user.id)')
            ->where('LOWER(_user.email) = :email')
            ->setParameter('email', $email)
            ->andWhere('_user.id <> :id')
            ->setParameter('id', $user->id)
            ->getQuery()
            ->getSingleScalarResult();

        $history = (int) $this->em
            ->getRepository(UserEmailEntity::class)
            ->createQueryBuilder('_email')
            ->select('COUNT(_email.id)')
            ->where('LOWER(_email.email) = :email')
            ->setParameter('email', $email)
            ->andWhere('_email.user <> :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleScalarResult();

        return $count + $history > 0;
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function send(string $to, UserEntity $user, MailType $type, string $template, array $parameters) : void
    {
        if (!$this->translator instanceof LocaleAwareInterface) {
            throw new Exception('Unknown translator without locale');
        }

        $subject = (string) $this->translator->translate('web-user-changeEmail.mail.' . $template . '.subject');

        $mail = $this->mailBuilderFactory->create();
        $mail->addTo($to, $user->name . ' ' . $user->surname);
        $mail->setSubject($subject);
        $mail->setTemplateFile($this->mailTemplates->changeEmail . '/' . $template . '.' . $this->translator->getLocale() . '.latte');
        $mail->setParameters($parameters);
        $mail->send();

        $this->mailLog->log($to, $type, $subject);
        $this->em->flush();
    }
}
