<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Core\IdentityFactory;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\BuiltInRole;
use Nette\Security\IIdentity;
use Tests\Support\MutationTester;

/**
 * The identity kept in the session (IdentityFactory): the id, ALL the roles of the user, the user name and the two markers.
 *
 * Target: app/Core/IdentityFactory.php
 * Missed because: every test used a user with ONE role, and nobody read the user name or the other data of the identity
 * Found: 2026-12-18 by `make infection`
 */
class IdentityFactoryCest
{
    public function theIdentityHoldsTheIdTheUserNameAndEveryRoleOfTheUser(MutationTester $I) : void
    {
        $user = $I->createUser('inidmany', true, BuiltInRole::Normal->value);
        $admin = $I->em()->getRepository(RoleEntity::class)->findOneBy(['name' => BuiltInRole::Admin->value]);
        $I->assertNotNull($admin);
        $user->addRoleEntity($admin);
        $I->em()->flush();

        $identity = $this->identity($I, $user, 77);

        $I->assertSame($user->id, $identity->getId());
        $roles = $identity->getRoles();
        sort($roles);
        $I->assertSame([BuiltInRole::Admin->value, BuiltInRole::Normal->value], $roles);
        $data = $identity->getData();
        $I->assertSame($user->username, $data['username']);
        $I->assertSame(77, $data[IdentityFactory::DEVICE]);
        $I->assertIsString($data[IdentityFactory::FINGERPRINT]);
        $I->assertSame(hash('sha256', $user->password), $data[IdentityFactory::FINGERPRINT]);
    }

    public function aUserWithoutRolesHasNoRolesAndNoDevice(MutationTester $I) : void
    {
        $user = $I->createUser('inidnone');

        $identity = $this->identity($I, $user, null);

        $I->assertSame([], $identity->getRoles());
        $I->assertNull($identity->getData()[IdentityFactory::DEVICE]);
    }

    private function identity(MutationTester $I, UserEntity $user, ?int $device) : IIdentity
    {
        return $I->grabService(IdentityFactory::class)->create($user, $device);
    }
}
