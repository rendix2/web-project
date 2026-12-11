<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Model\Entity\MailEntity;
use App\Model\Entity\UserActivationEntity;
use App\Model\Facade\ActivationFacade;
use DateTimeImmutable;
use Tests\Support\MutationTester;

/**
 * What ActivationFacade promises: a new activation link looks only at the activation of that account.
 *
 * Target: app/Model/Facade/ActivationFacade.php
 * Missed because: the lookup of the activation of THAT user was not asserted
 * Found: 2026-12-17 by `make infection` (the facade was split by action 2026-12-18)
 */
class ActivationFacadeBehaviourCest
{
    public function aNewActivationLinkLooksOnlyAtTheActivationOfThatAccount(MutationTester $I) : void
    {
        $waiting = $I->createUser('infacwait', false);
        $activation = new UserActivationEntity(new DateTimeImmutable());
        $activation->user = $waiting;
        $activation->activationKeyHash = hash('sha256', 'oldkey' . $waiting->id);
        $activation->validUntil = new DateTimeImmutable('-1 hour');
        $I->em()->persist($activation);
        $I->em()->flush();
        // an account an administrator deactivated: it has no waiting activation and must not get one of another account
        $deactivated = $I->createUser('infacdeact', false);

        $I->grabService(ActivationFacade::class)->resendActivation($deactivated->email);

        $I->assertSame(
            [],
            $I->em()->getRepository(MailEntity::class)->findBy(['emailTo' => $deactivated->email]),
            'A link was sent to an account without a waiting activation.'
        );
        $I->assertSame(
            hash('sha256', 'oldkey' . $waiting->id),
            $I->em()->getRepository(UserActivationEntity::class)->findOneBy(['user' => $waiting->id])?->activationKeyHash,
            'The activation of ANOTHER account was replaced.'
        );
    }
}
