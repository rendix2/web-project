<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Entity\UserEntity;
use App\Model\Facade\SignedInDevicesFacade;
use DateTimeImmutable;
use Tests\Support\MutationTester;

/**
 * The list of the devices and signing them out, exactly (SignedInDevicesFacade): only valid records, the newest first, one
 * device of the user only, all but the kept one.
 *
 * Target: app/Model/Facade/SignedInDevicesFacade.php
 * Missed because: the order, the expiry and the "kept" device were not asserted; "sign out the others" was never tried with another user
 * Found: 2026-12-17 by `make infection`
 */
class SignedInDevicesFacadeCest
{
    public function theListHoldsOnlyValidDevicesOfThatUserTheNewestFirst(MutationTester $I) : void
    {
        $user = $I->createUser('indevlist');
        $other = $I->createUser('indevlistother');
        $oldest = $this->device($I, $user, 'oldest', '-3 days', '+5 days');
        $newest = $this->device($I, $user, 'newest', '-1 day', '+5 days');
        $middle = $this->device($I, $user, 'middle', '-2 days', '+5 days');
        $this->device($I, $user, 'expired', '-1 hour', '-1 minute');
        $this->device($I, $other, 'foreign', '-1 day', '+5 days');

        $devices = $I->grabService(SignedInDevicesFacade::class)->devicesOf($user);

        $I->assertSame([$newest->id, $middle->id, $oldest->id], array_map(static fn (UserAutoLoginEntity $device) : int => $device->id, $devices));
    }

    public function devicesCreatedAtTheSameTimeAreOrderedByTheNewestId(MutationTester $I) : void
    {
        $user = $I->createUser('indevsame');
        $first = $this->device($I, $user, 'first', '-1 day', '+5 days');
        $second = $this->device($I, $user, 'second', '-1 day', '+5 days');
        $second->createdAt = $first->createdAt;
        $I->em()->flush();

        $devices = $I->grabService(SignedInDevicesFacade::class)->devicesOf($user);

        $I->assertSame([$second->id, $first->id], array_map(static fn (UserAutoLoginEntity $device) : int => $device->id, $devices));
    }

    public function signingOutRemovesOnlyThatDeviceOfThatUser(MutationTester $I) : void
    {
        $user = $I->createUser('indevout');
        $other = $I->createUser('indevoutother');
        $mine = $this->device($I, $user, 'mine', '-1 day', '+5 days');
        $kept = $this->device($I, $user, 'kept', '-1 day', '+5 days');
        $foreign = $this->device($I, $other, 'foreign', '-1 day', '+5 days');
        $facade = $I->grabService(SignedInDevicesFacade::class);
        $mineId = $mine->id;
        $foreignId = $foreign->id;
        // loaded: a lazy collection would ask the database and hide a device that stays in memory
        $I->assertCount(2, $user->autoLogins->toArray());

        $I->assertFalse($facade->signOut($user, $foreignId), 'A device of somebody else was signed out.');
        $I->assertTrue($facade->signOut($user, $mineId));
        $I->assertFalse($facade->signOut($user, $mineId), 'A device that is gone was signed out again.');

        $user->surname = 'Changed';
        $I->em()->flush();

        $I->assertSame([$kept->id], $this->idsOf($I, $user), 'A signed out device came back with the next flush of the user.');
        $I->assertSame([$foreignId], $this->idsOf($I, $other));
        $I->assertSame(
            [$kept->id],
            array_map(static fn (UserAutoLoginEntity $device) : int => $device->id, $user->autoLogins->getValues()),
            'The device stays in the list of the user in memory.'
        );
    }

    public function signingOutOthersKeepsTheGivenDeviceOnlyAndNobodyElses(MutationTester $I) : void
    {
        $user = $I->createUser('indevothers');
        $other = $I->createUser('indevothersother');
        $this->device($I, $user, 'a', '-3 days', '+5 days');
        $b = $this->device($I, $user, 'b', '-2 days', '+5 days');
        $this->device($I, $user, 'c', '-1 day', '+5 days');
        $foreign = $this->device($I, $other, 'foreign', '-1 day', '+5 days');
        $facade = $I->grabService(SignedInDevicesFacade::class);
        $keptId = $b->id;
        $foreignId = $foreign->id;
        $I->assertCount(3, $user->autoLogins->toArray());

        $sessionKey = $user->sessionKey;

        $facade->signOutOthers($user, $keptId);

        $I->assertNotSame($sessionKey, $user->sessionKey, 'A session without "stay logged in" goes on.');

        $I->assertSame([$keptId], $this->idsOf($I, $user));
        $I->assertSame([$foreignId], $this->idsOf($I, $other));
        $I->assertSame(
            [$keptId],
            array_map(static fn (UserAutoLoginEntity $device) : int => $device->id, $user->autoLogins->getValues()),
            'The signed out devices stay in the list of the user in memory.'
        );

        $facade->signOutOthers($user, null);

        $I->assertSame([], $this->idsOf($I, $user), 'No kept device means all are signed out.');
        $I->assertSame([$foreignId], $this->idsOf($I, $other));
    }

    private function device(MutationTester $I, UserEntity $user, string $tag, string $created, string $validUntil) : UserAutoLoginEntity
    {
        $device = new UserAutoLoginEntity(new DateTimeImmutable());
        $device->user = $user;
        $device->seriesHash = hash('sha256', 'series' . $tag . $user->id);
        $device->tokenHash = hash('sha256', $tag . $user->id);
        $device->ipAddress = '203.0.113.5';
        $device->createdAt = new DateTimeImmutable($created);
        $device->validUntil = new DateTimeImmutable($validUntil);
        $user->autoLogins->add($device);
        $I->em()->persist($device);
        $I->em()->flush();

        return $device;
    }

    /**
     * @return list<int>
     */
    private function idsOf(MutationTester $I, UserEntity $user) : array
    {
        $ids = [];

        foreach ($I->em()->getRepository(UserAutoLoginEntity::class)->findBy(['user' => $user->id], ['id' => 'ASC']) as $device) {
            $ids[] = $device->id;
        }

        return $ids;
    }
}
