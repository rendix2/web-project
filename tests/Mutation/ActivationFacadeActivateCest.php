<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Model\Entity\UserActivationEntity;
use App\Model\Entity\UserEntity;
use App\Model\Facade\ActivationFacade;
use DateTimeImmutable;
use Tests\Support\MutationTester;

/**
 * The link of the activation mail: only the right key of THAT account activates it, once, and not after it expired.
 *
 * Target: app/Model/Facade/ActivationFacade.php
 * Missed because: nothing asserted that a wrong key (or the key of another account) leaves the account inactive; the lookup by the key
 * hash could be dropped and the first activation of the account would be taken
 * Found: 2026-12-18 by `make infection`
 */
class ActivationFacadeActivateCest
{
    public function theRightKeyActivatesTheAccountAndIsUsedUp(MutationTester $I) : void
    {
        $user = $I->createUser('actright', false);
        $this->waitFor($I, $user, 'right-key', '+1 hour');

        $activated = $I->grabService(ActivationFacade::class)->activate((string) $user->id, 'right-key');

        $I->assertTrue($activated);
        $I->assertTrue($I->reload(UserEntity::class, $user->id)?->isActive);
        $I->assertSame(0, $I->em()->getRepository(UserActivationEntity::class)->count(['user' => $user->id]), 'The used key still works.');
        $I->assertFalse($I->grabService(ActivationFacade::class)->activate((string) $user->id, 'right-key'), 'The key works twice.');
    }

    public function aWrongKeyLeavesTheAccountInactiveAndTheActivationWaiting(MutationTester $I) : void
    {
        $user = $I->createUser('actwrong', false);
        $this->waitFor($I, $user, 'right-key', '+1 hour');

        $activated = $I->grabService(ActivationFacade::class)->activate((string) $user->id, 'another-key');

        $I->assertFalse($activated);
        $I->assertFalse($I->reload(UserEntity::class, $user->id)?->isActive);
        $I->assertSame(1, $I->em()->getRepository(UserActivationEntity::class)->count(['user' => $user->id]));
    }

    public function theKeyOfAnotherAccountDoesNotActivateThisOne(MutationTester $I) : void
    {
        $mine = $I->createUser('actmine', false);
        $other = $I->createUser('actother', false);
        $this->waitFor($I, $mine, 'mine-key', '+1 hour');
        $this->waitFor($I, $other, 'other-key', '+1 hour');

        $activated = $I->grabService(ActivationFacade::class)->activate((string) $mine->id, 'other-key');

        $I->assertFalse($activated);
        $I->assertFalse($I->reload(UserEntity::class, $mine->id)?->isActive);
        $I->assertFalse($I->reload(UserEntity::class, $other->id)?->isActive, 'The account of the key was activated by somebody else.');
    }

    public function anExpiredKeyDoesNotActivate(MutationTester $I) : void
    {
        $user = $I->createUser('actexpired', false);
        $this->waitFor($I, $user, 'old-key', '-1 second');

        $activated = $I->grabService(ActivationFacade::class)->activate((string) $user->id, 'old-key');

        $I->assertFalse($activated);
        $I->assertFalse($I->reload(UserEntity::class, $user->id)?->isActive);
    }

    public function anUnknownOrMalformedIdActivatesNothing(MutationTester $I) : void
    {
        $user = $I->createUser('actid', false);
        $this->waitFor($I, $user, 'some-key', '+1 hour');
        $facade = $I->grabService(ActivationFacade::class);

        $I->assertFalse($facade->activate('999999999999', 'some-key'));
        $I->assertFalse($facade->activate('abc', 'some-key'));
        $I->assertFalse($facade->activate('', 'some-key'));
        $I->assertFalse($facade->activate('1 OR 1=1', 'some-key'));
        $I->assertFalse($I->reload(UserEntity::class, $user->id)?->isActive);
    }

    private function waitFor(MutationTester $I, UserEntity $user, string $key, string $validUntil) : void
    {
        $activation = new UserActivationEntity(new DateTimeImmutable());
        $activation->user = $user;
        $activation->activationKeyHash = hash('sha256', $key);
        $activation->validUntil = new DateTimeImmutable($validUntil);
        $I->em()->persist($activation);
        $I->em()->flush();
    }
}
