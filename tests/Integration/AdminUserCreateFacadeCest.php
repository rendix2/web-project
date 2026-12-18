<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordEntity;
use App\Model\Facade\AdminUserCreateFacade;
use App\UI\Admin\User\Create\CreateUserValues;
use Nette\Security\Passwords;
use Tests\Support\IntegrationTester;

/**
 * AdminUserCreateFacade: an account made by an administrator has its hash and the first line of both histories, and nothing else.
 */
class AdminUserCreateFacadeCest
{
    public function theAccountHasItsFieldsOneHashAndBothFirstHistoryLines(IntegrationTester $I) : void
    {
        $tag = 'facadecreate' . random_int(100000, 999999);

        $created = $I->grabService(AdminUserCreateFacade::class)->create($this->values($tag, true));

        $I->em()->clear();
        $saved = $I->em()->getRepository(UserEntity::class)->findOneByUsername($tag);
        $I->assertNotNull($saved);
        $I->assertSame($created->id, $saved->id);
        $I->assertSame('Created', $saved->name);
        $I->assertSame('Person', $saved->surname);
        $I->assertSame($tag . '@example.com', $saved->email);
        $I->assertTrue($saved->isActive);
        $I->assertNull($saved->updatedAt, 'A new account was already "updated".');
        $I->assertNotSame(IntegrationTester::PASSWORD, $saved->password, 'The password is stored as it was typed.');
        $I->assertTrue($I->grabService(Passwords::class)->verify(IntegrationTester::PASSWORD, $saved->password));

        $passwords = $I->em()->getRepository(UserPasswordEntity::class)->findBy(['user' => $saved->id]);
        $I->assertCount(1, $passwords);
        $I->assertSame($saved->password, $passwords[0]->password);

        $emails = $I->em()->getRepository(UserEmailEntity::class)->findBy(['user' => $saved->id]);
        $I->assertCount(1, $emails);
        $I->assertSame($tag . '@example.com', $emails[0]->email);
        $I->assertCount(0, $saved->roles, 'A new account got a role nobody gave it.');
    }

    public function anInactiveAccountStaysInactive(IntegrationTester $I) : void
    {
        $tag = 'facadeinactive' . random_int(100000, 999999);

        $I->grabService(AdminUserCreateFacade::class)->create($this->values($tag, false));

        $I->em()->clear();
        $saved = $I->em()->getRepository(UserEntity::class)->findOneByUsername($tag);
        $I->assertNotNull($saved);
        $I->assertFalse($saved->isActive);
    }

    private function values(string $tag, bool $isActive) : CreateUserValues
    {
        $values = new CreateUserValues();
        $values->name = 'Created';
        $values->surname = 'Person';
        $values->username = $tag;
        $values->email = $tag . '@example.com';
        $values->password = IntegrationTester::PASSWORD;
        $values->isActive = $isActive;

        return $values;
    }
}
