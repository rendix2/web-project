<?php declare(strict_types=1);

namespace App\Model\Facade;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserActivationEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\ActivationResult;
use App\Model\Enum\CurrentPasswordResult;
use App\Model\Enum\MailType;
use App\Model\Rule\ExpiryRule;
use App\Model\Rule\RecordIdRule;
use App\Model\Rule\ResendActivationRule;
use App\Service\AccountUseService;
use App\Service\CurrentPasswordCheckService;
use App\Service\LinkTokenService;
use App\Service\RegistrationMailService;
use Psr\Clock\ClockInterface;

/**
 * The activation of an account: the link from the mail, and a new link for an account that still waits for its activation.
 */
class ActivationFacade
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly LinkTokenService $linkTokens,
        private readonly RecordIdRule $recordIdRule,
        private readonly RegistrationMailService $registrationMail,
        private readonly ClockInterface $clock,
        private readonly ExpiryRule $expiry,
        private readonly ResendActivationRule $resendRule,
        private readonly AccountUseService $accountUse,
        private readonly CurrentPasswordCheckService $passwords,
    )
    {
    }

    /**
     * The link of the mail and the password of the registration: who only registered the address of somebody else does not get the
     * account by their click. An invalid link says nothing more (no such user, a wrong or used key, an expired one).
     */
    public function activate(string $userId, #[\SensitiveParameter] string $key, #[\SensitiveParameter] string $password) : ActivationResult
    {
        $id = $this->recordIdRule->parse($userId);
        $activation = null;

        if ($id !== null) {
            /** @var ?UserActivationEntity $activation */
            $activation = $this->em
                ->getRepository(UserActivationEntity::class)
                ->createQueryBuilder('_activation')
                ->where('_activation.activationKeyHash = :hash')
                ->setParameter(
                    'hash',
                    $this->linkTokens
                        ->hash($key),
                )
                ->andWhere('_activation.user = :user')
                ->setParameter('user', $id)
                ->getQuery()
                ->getOneOrNullResult();
        }

        if ($activation === null || $this->expiry->isExpired($activation->validUntil, $this->clock->now())) {
            return ActivationResult::InvalidLink;
        }

        $checked = $this->passwords->check($activation->user, $password);

        if ($checked !== CurrentPasswordResult::Correct) {
            return $checked === CurrentPasswordResult::Blocked ? ActivationResult::Blocked : ActivationResult::WrongPassword;
        }

        $activation->user->isActive = true;
        $activation->user->updatedAt = $this->clock->now();

        $this->em->remove($activation);
        $this->em->flush();

        return ActivationResult::Activated;
    }

    /**
     * A new activation link for an account that still waits for its activation: a new key, valid for another day, the old one
     * stops working. Nothing happens for an unknown e-mail, an active account, or one without a waiting activation (an
     * administrator deactivated it - he must not be able to activate himself again).
     */
    public function resendActivation(string $email) : void
    {
        $this->em
            ->wrapInTransaction(
                function () use ($email) : void {
                    $userEntity = $this->em->getRepository(UserEntity::class)->findOneByEmail($email);

                    // a used account is not waiting for its activation, whatever row is left with it
                    if ($userEntity === null || $this->accountUse->isUsed($userEntity)) {
                        return;
                    }

                    $activation = $this->resendRule
                        ->activationToRenew(
                            $userEntity->isActive,
                            function () use ($userEntity) : ?UserActivationEntity {
                                return $this->em->getRepository(UserActivationEntity::class)->findOneBy(['user' => $userEntity]);
                            },
                        );

                    if ($activation === null) {
                        return;
                    }

                    $activationKey = $this->linkTokens->generate();
                    $activation->activationKeyHash = $this->linkTokens->hash($activationKey);
                    $activation->validUntil = $this->clock->now()->modify('+1 day');
                    $activation->updatedAt = $this->clock->now();

                    // saved when the transaction ends (wrapInTransaction flushes); a mail that cannot be sent rolls it back
                    $this->registrationMail->send($userEntity, $activationKey, MailType::ActivationResend);
                }
            );
    }
}
