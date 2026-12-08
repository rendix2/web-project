<?php declare(strict_types=1);

namespace App\Model\Facade;

use App\Core\MailTemplateDirectories;
use App\Database\EntityManagerDecorator;
use App\Forms\Mapper\UserFormMapper;
use App\Model\Entity\UserActivationEntity;
use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordEntity;
use App\Model\Enum\MailType;
use App\Service\LinkTokenService;
use App\Service\MailLogService;
use App\Service\PasswordChangedMailService;
use App\Service\PendingRequestsService;
use App\Service\UserEmailChangeService;
use App\Service\UserPasswordService;
use App\UI\Admin\User\Edit\EditUserValues;
use App\UI\Web\User\Registration\RegistrationValues;
use Contributte\Mailing\IMailBuilderFactory;
use DateTimeImmutable;
use Exception;
use Nette\Localization\Translator;
use Nette\Security\Passwords;
use Symfony\Contracts\Translation\LocaleAwareInterface;

/**
 * class UserFacade
 *
 * @package App\Model\Facade
 */
class UserFacade
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly UserFormMapper         $userFormMapper,
        private readonly Passwords              $passwords,
        private readonly IMailBuilderFactory    $mailBuilderFactory,
        private readonly Translator             $translator,
        private readonly MailTemplateDirectories $mailTemplates,
        private readonly LinkTokenService       $linkTokens,
        private readonly PendingRequestsService $pendingRequests,
        private readonly MailLogService         $mailLog,
        private readonly PasswordChangedMailService $passwordChangedMail,
        private readonly UserPasswordService    $userPasswords,
        private readonly UserEmailChangeService $emailChanges,
    )
    {
    }

    public function register(RegistrationValues $values) : void
    {
        $registerFunction = function () use ($values) : void {
            $activationKey = $this->linkTokens->generate();
            $userEntity = $this->registerInternal($values, $activationKey);

            $this->sendRegistrationMail($userEntity, $activationKey, MailType::Registration);
        };

        $this->em->wrapInTransaction($registerFunction);
    }

    /**
     * A new activation link for an account that still waits for its activation: a new key, valid for another day, the old one
     * stops working. Nothing happens for an unknown e-mail, an active account, or one without a waiting activation (an
     * administrator deactivated it - he must not be able to activate himself again).
     */
    public function resendActivation(string $email) : void
    {
        $this->em->wrapInTransaction(
            function () use ($email) : void {
                $userEntity = $this->em->getRepository(UserEntity::class)->findOneByEmail($email);

                if ($userEntity === null || $userEntity->isActive) {
                    return;
                }

                $activation = $this->em->getRepository(UserActivationEntity::class)->findOneBy(['user' => $userEntity]);

                if ($activation === null) {
                    return;
                }

                $activationKey = $this->linkTokens->generate();
                $activation->activationKeyHash = $this->linkTokens->hash($activationKey);
                $activation->validUntil = new DateTimeImmutable('+1 day');
                $activation->updatedAt = new DateTimeImmutable();

                $this->em->flush();

                $this->sendRegistrationMail($userEntity, $activationKey, MailType::ActivationResend);
            }
        );
    }

    /**
     * The administrator changes the plain fields. The e-mail: changeEmail(), the password: changePassword().
     */
    public function update(string $uuid, EditUserValues $values) : UserEntity
    {
        return $this->em->wrapInTransaction(
            function () use ($uuid, $values) : UserEntity {
                $userEntity = $this->userByUuid($uuid);
                $wasActive = $userEntity->isActive;

                $this->userFormMapper->apply($values, $userEntity);

                $userEntity->forgetActivationDecidedByAdmin($wasActive);

                if (!$values->isActive) {
                    // a deactivated user keeps nothing that logs him in (his session ends at the next request, AutoLoginService)
                    $userEntity->autoLogins->clear();
                    $this->pendingRequests->revoke($userEntity);
                }

                $userEntity->updatedAt = new DateTimeImmutable();
                $this->em->flush();

                return $userEntity;
            }
        );
    }

    /**
     * The administrator changes the e-mail; false = it is the current one. The history remembers it, waiting links end and the
     * OLD address is told.
     */
    public function changeEmail(string $uuid, string $email) : bool
    {
        $userEntity = $this->userByUuid($uuid);
        $oldEmail = $userEntity->email;

        if (mb_strtolower($email) === mb_strtolower($oldEmail)) {
            return false;
        }

        $this->em->wrapInTransaction(
            function () use ($userEntity, $email) : void {
                $userEntity->changeEmail($email);
                $userEntity->updatedAt = new DateTimeImmutable();
                $this->pendingRequests->revoke($userEntity);
                $this->em->flush();
            }
        );

        $this->emailChanges->tellAboutChangeByAdministrator($userEntity, $oldEmail);

        return true;
    }

    /**
     * The administrator sets a new password (the form refuses a used one). The history remembers it, the "stay logged in" records
     * and waiting links end and the owner is told.
     */
    public function changePassword(string $uuid, string $plain) : UserEntity
    {
        $userEntity = $this->userByUuid($uuid);

        $this->em->wrapInTransaction(
            function () use ($userEntity, $plain) : void {
                $this->userPasswords->apply($userEntity, $plain);
                $userEntity->autoLogins->clear();
                $this->pendingRequests->revoke($userEntity);
                $this->em->flush();
            }
        );

        $this->passwordChangedMail->send($userEntity);

        return $userEntity;
    }

    public function activate(string $userId, string $key) : void
    {
        $activation = $this->em
            ->getRepository(UserActivationEntity::class)
            ->findOneBy(
                [
                    'activationKeyHash' => $this->linkTokens->hash($key),
                    'user' => $userId,
                ]
            );

        if ($activation === null || (new DateTimeImmutable()) > $activation->validUntil) {
            throw new Exception('Invalid or expired activation key');
        }

        $user = $activation->user;
        $user->isActive = true;
        $user->updatedAt = new DateTimeImmutable();

        $this->em->remove($activation);
        $this->em->flush();
    }

    private function userByUuid(string $uuid) : UserEntity
    {
        $userEntity = $this->em->getRepository(UserEntity::class)->findOneByUuid($uuid);

        if ($userEntity === null) {
            throw new Exception('User not found');
        }

        return $userEntity;
    }

    private function registerInternal(RegistrationValues $values, string $activationKey) : UserEntity
    {
        $userEntity = new UserEntity();
        $password = $this->passwords->hash($values->password);

        $userEntity->name = $values->name;
        $userEntity->surname = $values->surname;
        $userEntity->username = $values->username;
        $userEntity->email = $values->email;
        $userEntity->password = $password;
        $userEntity->isActive = false;

        $userPasswordEntity = new UserPasswordEntity();
        $userPasswordEntity->user = $userEntity;
        $userPasswordEntity->password = $password;

        $userEntity->addUserPasswordEntity($userPasswordEntity);

        $userEmailEntity = new UserEmailEntity();
        $userEmailEntity->email = $values->email;
        $userEmailEntity->user = $userEntity;

        $userEntity->addUserEmailEntity($userEmailEntity);

        $userActivationEntity = new UserActivationEntity();
        $userActivationEntity->user = $userEntity;
        $userActivationEntity->activationKeyHash = $this->linkTokens->hash($activationKey);

        $userEntity->addUserActivationEntity($userActivationEntity);

        $this->em->persist($userEntity);
        $this->em->flush();

        return $userEntity;
    }

    private function sendRegistrationMail(UserEntity $userEntity, string $activationKey, MailType $type) : void
    {
        $mail = $this->mailBuilderFactory->create();

        $subject = (string) $this->translator->translate('web-user-registration.mail.subject');

        $mail->addTo($userEntity->email, $userEntity->name . ' ' . $userEntity->surname);
        $mail->setSubject($subject);

        if ($this->translator instanceof LocaleAwareInterface) {
            $mail->setTemplateFile($this->mailTemplates->registration . '/registration.' . $this->translator->getLocale() . '.latte');
        } else {
            throw new Exception('Unknown translator without locale');
        }

        $mail->setParameters(
            [
                'name' => $userEntity->name,
                'surname' => $userEntity->surname,
                'username' => $userEntity->username,
                'userEntity' => $userEntity,
                'activationKey' => $activationKey,
            ]
        );

        $mail->send();

        $this->mailLog->log($userEntity->email, $type, $subject);
    }
}
