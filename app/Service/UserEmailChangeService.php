<?php declare(strict_types=1);

namespace App\Service;

use App\Core\MailTemplateDirectories;
use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserEmailChangeRequestEntity;
use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\MailType;
use Contributte\Mailing\IMailBuilderFactory;
use DateTimeImmutable;
use Exception;
use Nette\Localization\Translator;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Throwable;
use Tracy\Debugger;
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
    )
    {
    }

    /**
     * @throws Throwable the mail could not be sent (the request is removed again)
     */
    public function request(UserEntity $user, string $newEmail) : void
    {
        $newEmail = $this->normalize($newEmail);

        $this->em
            ->createQueryBuilder()
            ->delete(UserEmailChangeRequestEntity::class, '_request')
            ->where('_request.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->execute();

        $token = $this->linkTokens->generate();
        $cancelToken = $this->linkTokens->generate();

        $request = new UserEmailChangeRequestEntity();
        $request->user = $user;
        $request->newEmail = $newEmail;
        $request->tokenHash = $this->linkTokens->hash($token);
        $request->cancelTokenHash = $this->linkTokens->hash($cancelToken);

        $this->em->persist($request);
        $this->em->flush();

        try {
            $this->send($newEmail, $user, MailType::EmailChangeConfirm, 'confirm', ['userEntity' => $user, 'token' => $token, 'newEmail' => $newEmail]);
            $this->send($user->email, $user, MailType::EmailChangeRequested, 'requested', ['userEntity' => $user, 'newEmail' => $newEmail, 'cancelToken' => $cancelToken]);
        } catch (Throwable $exception) {
            $this->em->remove($request);
            $this->em->flush();

            throw $exception;
        }
    }

    /**
     * @throws EmailChangeException
     */
    public function confirm(string $userId, string $token) : UserEntity
    {
        $request = ctype_digit($userId) && preg_match('~^[0-9a-f]{64}$~', $token) === 1
            ? $this->em->getRepository(UserEmailChangeRequestEntity::class)->findOneBy(['user' => $userId, 'tokenHash' => $this->linkTokens->hash($token)])
            : null;

        if ($request === null) {
            throw new EmailChangeException('invalid');
        }

        if ($request->validUntil < new DateTimeImmutable()) {
            $this->em->remove($request);
            $this->em->flush();

            throw new EmailChangeException('invalid');
        }

        $user = $request->user;
        $newEmail = $request->newEmail;

        if ($this->isTakenByAnother($user, $newEmail)) {
            $this->em->remove($request);
            $this->em->flush();

            throw new EmailChangeException('taken');
        }

        $oldEmail = $user->email;

        $user->changeEmail($newEmail);
        $user->updatedAt = new DateTimeImmutable();

        $this->em->remove($request);
        $this->em->flush();
        // a forgotten password link that waits in the old mailbox must not work any more
        $this->pendingRequests->revoke($user);

        try {
            $this->send($oldEmail, $user, MailType::EmailChanged, 'changed', ['userEntity' => $user, 'newEmail' => $newEmail]);
        } catch (Throwable $exception) {
            // the e-mail IS changed, only the notice failed
            Debugger::log($exception, ILogger::EXCEPTION);
        }

        return $user;
    }

    /**
     * An administrator has changed the e-mail: the old address is told. Never throws, the e-mail IS changed.
     */
    public function tellAboutChangeByAdministrator(UserEntity $user, string $oldEmail) : void
    {
        try {
            $this->send($oldEmail, $user, MailType::EmailChanged, 'changedByAdmin', ['userEntity' => $user, 'newEmail' => $user->email]);
        } catch (Throwable $exception) {
            Debugger::log($exception, ILogger::EXCEPTION);
        }
    }

    /**
     * The link "it was not me" of the warning sent to the current address; false = no such waiting request.
     */
    public function cancel(string $userId, string $cancelToken) : bool
    {
        $request = ctype_digit($userId)
            ? $this->em->getRepository(UserEmailChangeRequestEntity::class)->findOneBy(['user' => $userId, 'cancelTokenHash' => $this->linkTokens->hash($cancelToken)])
            : null;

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

    private function normalize(string $email) : string
    {
        return mb_strtolower(trim($email));
    }
}
