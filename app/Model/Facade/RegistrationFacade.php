<?php declare(strict_types=1);

namespace App\Model\Facade;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserActivationEntity;
use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordEntity;
use App\Model\Enum\MailType;
use App\Service\DefaultLanguageService;
use App\Service\LinkTokenService;
use App\Service\RegistrationMailService;
use App\UI\Web\User\Registration\RegistrationValues;
use Nette\Security\Passwords;
use Psr\Clock\ClockInterface;

/**
 * The registration: an inactive account with its first password, its first e-mail and the activation key, and the mail with the link.
 */
class RegistrationFacade
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly ClockInterface $clock,
        private readonly Passwords $passwords,
        private readonly LinkTokenService $linkTokens,
        private readonly RegistrationMailService $registrationMail,
        private readonly DefaultLanguageService $defaultLanguage,
    )
    {
    }

    public function register(RegistrationValues $values) : void
    {
        $registerFunction = function () use ($values) : void {
            $activationKey = $this->linkTokens->generate();
            $userEntity = $this->create($values, $activationKey);

            $this->registrationMail->send($userEntity, $activationKey, MailType::Registration);
        };

        $this->em->wrapInTransaction($registerFunction);
    }

    private function create(RegistrationValues $values, #[\SensitiveParameter] string $activationKey) : UserEntity
    {
        $userEntity = new UserEntity($this->clock->now());
        $password = $this->passwords->hash($values->password);

        $userEntity->name = $values->name;
        $userEntity->surname = $values->surname;
        $userEntity->username = $values->username;
        $userEntity->email = $values->email;
        $userEntity->password = $password;
        $userEntity->isActive = false;
        $userEntity->language = $this->defaultLanguage->get();

        $userPasswordEntity = new UserPasswordEntity($this->clock->now());
        $userPasswordEntity->user = $userEntity;
        $userPasswordEntity->password = $password;

        $userEntity->addUserPasswordEntity($userPasswordEntity);

        $userEmailEntity = new UserEmailEntity($this->clock->now());
        $userEmailEntity->email = $values->email;
        $userEmailEntity->user = $userEntity;

        $userEntity->addUserEmailEntity($userEmailEntity);

        $userActivationEntity = new UserActivationEntity($this->clock->now());
        $userActivationEntity->user = $userEntity;
        $userActivationEntity->activationKeyHash = $this->linkTokens->hash($activationKey);

        $userEntity->addUserActivationEntity($userActivationEntity);

        $this->em->persist($userEntity);
        $this->em->flush();

        return $userEntity;
    }
}
