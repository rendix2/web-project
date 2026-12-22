<?php declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\IdentityFactory;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use DateTimeImmutable;
use Nette\Security\IIdentity;
use Nette\Security\SimpleIdentity;
use Tests\Support\UnitTester;

/**
 * IdentityFactory: the identity holds a fingerprint of the password hash, so a changed password ends the other sessions.
 */
class IdentityFactoryCest
{
    public function theIdentityHasTheIdTheRolesAndTheData(UnitTester $I) : void
    {
        $user = $this->user('hash-1', ['Admin', 'Editor']);

        $identity = $this->create(new IdentityFactory(), $user, 7);

        $I->assertSame(5, $identity->getId());
        $I->assertSame(['Admin', 'Editor'], $identity->getRoles());
        $I->assertSame('alice', $identity->getData()['username']);
        $I->assertSame(7, $identity->getData()[IdentityFactory::DEVICE]);
        $I->assertSame(hash('sha256', 'hash-1'), $identity->getData()[IdentityFactory::FINGERPRINT]);
    }

    public function withoutDeviceTheRecordIsNull(UnitTester $I) : void
    {
        $identity = $this->create(new IdentityFactory(), $this->user('h', []));

        $I->assertNull($identity->getData()[IdentityFactory::DEVICE]);
        $I->assertSame([], $identity->getRoles());
    }

    public function theIdentityIsCurrentUntilThePasswordChanges(UnitTester $I) : void
    {
        $factory = new IdentityFactory();
        $user = $this->user('hash-1', []);
        $identity = $this->create($factory, $user);

        $I->assertTrue($factory->isCurrent($identity, $user));

        $user->password = 'hash-2';

        $I->assertFalse($factory->isCurrent($identity, $user));
    }

    public function refreshMakesTheSessionFollowTheNewPassword(UnitTester $I) : void
    {
        $factory = new IdentityFactory();
        $user = $this->user('hash-1', []);
        $identity = $this->create($factory, $user);
        $user->password = 'hash-2';

        $factory->refresh($identity, $user);

        $I->assertTrue($factory->isCurrent($identity, $user));
        $I->assertSame(hash('sha256', 'hash-2'), $identity->getData()[IdentityFactory::FINGERPRINT]);
    }

    public function anIdentityWithoutFingerprintIsNeverCurrent(UnitTester $I) : void
    {
        $I->assertFalse(new IdentityFactory()->isCurrent(new SimpleIdentity(5, [], []), $this->user('hash-1', [])));
        $I->assertFalse(new IdentityFactory()->isCurrent(new SimpleIdentity(5, [], [IdentityFactory::FINGERPRINT => 123]), $this->user('hash-1', [])));
    }

    public function bindDeviceTiesTheSessionToRecordOrToNone(UnitTester $I) : void
    {
        $factory = new IdentityFactory();
        $identity = $this->create($factory, $this->user('h', []), 1);

        $factory->bindDevice($identity, 9);
        $I->assertSame(9, $identity->getData()[IdentityFactory::DEVICE]);

        $factory->bindDevice($identity, null);
        $I->assertNull($identity->getData()[IdentityFactory::DEVICE]);
    }

    private function create(IdentityFactory $factory, UserEntity $user, ?int $deviceId = null) : IIdentity
    {
        return $factory->create($user, $deviceId);
    }

    /**
     * @param list<string> $roles
     */
    private function user(string $passwordHash, array $roles) : UserEntity
    {
        $user = new UserEntity(new DateTimeImmutable());
        $user->id = 5;
        $user->username = 'alice';
        $user->password = $passwordHash;

        foreach ($roles as $name) {
            $role = new RoleEntity(new DateTimeImmutable());
            $role->name = $name;
            $user->roles->add($role);
        }

        return $user;
    }
}
