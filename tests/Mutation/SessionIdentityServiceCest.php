<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Core\AutoLoginService;
use App\Core\IdentityFactory;
use App\Core\SessionIdentityService;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Entity\UserEntity;
use DateTimeImmutable;
use Nette\Http\Session;
use Nette\Security\IIdentity;
use Tests\Support\MutationTester;

/**
 * Whether a session identity is still alive (SessionIdentityService), case by case: unknown and deactivated accounts end it (the
 * "stay logged in" records of a deactivated one go too), a changed password ends it with a notice, a device that was signed out ends
 * it even when the user has other devices, a living one is made again with the current data.
 *
 * Target: app/Core/SessionIdentityService.php
 * Missed because: a deactivated account was ended by the device check, not by its own branch; the other-device case was not asserted
 * Found: 2026-12-17 by `make infection`
 */
class SessionIdentityServiceCest
{
    public function livingSessionGetsFreshIdentityOfTheSameAccount(MutationTester $I) : void
    {
        $user = $I->createUser('insessok');
        $identity = $I->grabService(IdentityFactory::class)->create($user);

        $fresh = $I->grabService(SessionIdentityService::class)->wakeup($identity);

        $I->assertNotNull($fresh);
        $I->assertSame($user->id, $fresh->getId());
        $I->assertNotSame($identity, $fresh);
    }

    public function anAccountThatNoLongerExistsEndsTheSession(MutationTester $I) : void
    {
        $user = $I->createUser('insessgone');
        $identity = $I->grabService(IdentityFactory::class)->create($user);
        $I->em()->remove($user);
        $I->em()->flush();

        $I->assertNull($I->grabService(SessionIdentityService::class)->wakeup($identity));
    }

    public function aDeactivatedAccountEndsTheSessionAndItsStayLoggedInRecords(MutationTester $I) : void
    {
        $user = $I->createUser('insessoff');
        $device = $this->device($I, $user, 'off');
        $identity = $I->grabService(IdentityFactory::class)->create($user, $device->id);
        $userId = $user->id;
        $user->isActive = false;
        $I->em()->flush();

        $I->assertNull($I->grabService(SessionIdentityService::class)->wakeup($identity), 'A deactivated account kept its session.');
        // a session without "stay logged in" has no device record that could end it: only the deactivation does
        $plain = $I->grabService(IdentityFactory::class)->create($user);
        $I->assertNull($I->grabService(SessionIdentityService::class)->wakeup($plain), 'A deactivated account kept its session without a device.');

        $I->em()->clear();
        $I->assertSame(0, $I->em()->getRepository(UserAutoLoginEntity::class)->count(['user' => $userId]));
    }

    public function changedPasswordEndsTheSessionWithNotice(MutationTester $I) : void
    {
        $user = $I->createUser('insesspw');
        $identity = $I->grabService(IdentityFactory::class)->create($user);
        $user->password = 'another-hash-' . random_int(100000, 999999);
        $I->em()->flush();
        $session = $I->grabService(Session::class);

        $I->assertNull($I->grabService(SessionIdentityService::class)->wakeup($identity), 'A changed password kept the session.');

        $I->assertTrue($session->getSection(AutoLoginService::NOTICE_SECTION)->get(AutoLoginService::PASSWORD_CHANGED), 'The visitor is not told why.');
    }

    public function onlyChangedPasswordLeavesNotice(MutationTester $I) : void
    {
        $section = $I->grabService(Session::class)->getSection(AutoLoginService::NOTICE_SECTION);
        $section->remove(AutoLoginService::PASSWORD_CHANGED);
        $service = $I->grabService(SessionIdentityService::class);
        $factory = $I->grabService(IdentityFactory::class);
        $user = $I->createUser('insessquiet');

        $I->assertNotNull($service->wakeup($factory->create($user)));
        $I->assertNull($section->get(AutoLoginService::PASSWORD_CHANGED), 'A living session says that the password changed.');

        $user->isActive = false;
        $I->em()->flush();

        $I->assertNull($service->wakeup($factory->create($user)));
        $I->assertNull($section->get(AutoLoginService::PASSWORD_CHANGED), 'A deactivated account says that the password changed.');
    }

    public function aDeviceSignedOutEndsItsSessionEvenWhenTheUserHasOtherDevices(MutationTester $I) : void
    {
        $user = $I->createUser('insessdev');
        $signedOut = $this->device($I, $user, 'out');
        $other = $this->device($I, $user, 'other');
        $service = $I->grabService(SessionIdentityService::class);
        $factory = $I->grabService(IdentityFactory::class);
        $outId = $signedOut->id;
        $otherId = $other->id;
        $I->em()->remove($signedOut);
        $user->autoLogins->removeElement($signedOut);
        $I->em()->flush();

        $I->assertNull($service->wakeup($factory->create($user, $outId)), 'The session of a signed out device lives because the user has another device.');
        $alive = $service->wakeup($factory->create($user, $otherId));
        $I->assertInstanceOf(IIdentity::class, $alive);
        $I->assertSame($user->id, $alive->getId());
    }

    public function aDeviceOfSomebodyElseDoesNotKeepTheSessionAlive(MutationTester $I) : void
    {
        $user = $I->createUser('insessown');
        $other = $I->createUser('insessforeign');
        $foreign = $this->device($I, $other, 'foreign');
        $identity = $I->grabService(IdentityFactory::class)->create($user, $foreign->id);

        $I->assertNull($I->grabService(SessionIdentityService::class)->wakeup($identity));
    }

    private function device(MutationTester $I, UserEntity $user, string $tag) : UserAutoLoginEntity
    {
        $device = new UserAutoLoginEntity(new DateTimeImmutable());
        $device->user = $user;
        $device->seriesHash = hash('sha256', 'series' . $tag . $user->id);
        $device->tokenHash = hash('sha256', $tag . $user->id);
        $device->ipAddress = '203.0.113.60';
        $device->validUntil = new DateTimeImmutable('+5 days');
        $user->autoLogins->add($device);
        $I->em()->persist($device);
        $I->em()->flush();

        return $device;
    }
}
