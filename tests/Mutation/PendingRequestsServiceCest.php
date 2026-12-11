<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordRequestEntity;
use App\Service\PendingRequestsService;
use DateTimeImmutable;
use Tests\Support\MutationTester;

/**
 * Ending the waiting links of a user (PendingRequestsService::revoke()): the rows go, the collection the identity map holds goes empty too,
 * and the links of another user stay.
 *
 * Target: app/Service/PendingRequestsService.php
 * Missed because: no test had the collection of the password requests LOADED when the links were revoked
 * Found: 2026-12-18 by `make infection`
 */
class PendingRequestsServiceCest
{
    public function revokeEmptiesTheLoadedCollectionAndKeepsTheLinksOfOthers(MutationTester $I) : void
    {
        $user = $I->createUser('inpendall');
        $other = $I->createUser('inpendother');
        $this->request($I, $user, 'one');
        $this->request($I, $other, 'three');
        $id = $user->id;

        // the user is read again with the collection loaded
        $I->em()->clear();
        $loaded = $I->em()->getRepository(UserEntity::class)->find($id);
        $I->assertNotNull($loaded);
        $I->assertCount(1, $loaded->passwordRequests);

        $I->grabService(PendingRequestsService::class)->revoke($loaded);

        $I->assertCount(0, $loaded->passwordRequests, 'The collection in the identity map still holds the removed requests.');
        $I->assertSame(0, $I->em()->getRepository(UserPasswordRequestEntity::class)->count(['user' => $id]));
        $I->assertSame(1, $I->em()->getRepository(UserPasswordRequestEntity::class)->count(['user' => $other->id]));
    }

    private function request(MutationTester $I, UserEntity $user, string $key) : void
    {
        $request = new UserPasswordRequestEntity(new DateTimeImmutable());
        $request->user = $user;
        $request->forgetKeyHash = hash('sha256', $key . $user->id);
        $I->em()->persist($request);
        $I->em()->flush();
    }
}
