<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordRequestEntity;
use App\Model\Enum\LinkState;
use App\Model\Facade\PasswordResetFacade;
use DateTimeImmutable;
use Tests\Support\MutationTester;

/**
 * An expired reset link ends the request of ITS user only (a user has one waiting request at most, UNIQUE user_id) (PasswordResetFacade::inspect() -> forgetRequests()).
 *
 * Target: app/Model/Facade/PasswordResetFacade.php
 * Missed because: the test of the expiry had one user: a delete of EVERY request looked the same
 * Found: 2026-12-18 by `make infection`
 */
class PasswordResetLinkOfAnotherUserCest
{
    public function anExpiredLinkEndsTheRequestsOfItsUserOnly(MutationTester $I) : void
    {
        $user = $I->createUser('inresetexp');
        $other = $I->createUser('inresetexpother');
        $expired = $this->request($I, $user, 'expired');
        $this->request($I, $other, 'alive');
        $expired->validUntil = new DateTimeImmutable('-1 minute');
        $I->em()->flush();

        $facade = $I->grabService(PasswordResetFacade::class);
        $state = $I->linkStateOf(static fn () => $facade->check((string) $user->id, 'expired-' . $user->id));

        $I->assertSame(LinkState::Expired, $state);
        $I->em()->flush();
        $I->assertSame(0, $I->em()->getRepository(UserPasswordRequestEntity::class)->count(['user' => $user->id]), 'The expired request was kept.');
        $I->assertSame(1, $I->em()->getRepository(UserPasswordRequestEntity::class)->count(['user' => $other->id]), 'Another user lost the request.');
    }

    private function request(MutationTester $I, UserEntity $user, string $key) : UserPasswordRequestEntity
    {
        $request = new UserPasswordRequestEntity(new DateTimeImmutable());
        $request->user = $user;
        $request->forgetKeyHash = hash('sha256', $key . '-' . $user->id);
        $I->em()->persist($request);
        $I->em()->flush();

        return $request;
    }
}
