<?php declare(strict_types=1);

namespace Tests\Functional;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordEntity;
use Codeception\Util\Locator;
use DateTimeImmutable;
use Nette\Security\Passwords;
use Tests\Support\Data\DefaultLanguage;
use Tests\Support\FunctionalTester;

/**
 * The admin forms of the roles and the users <-> the entities, field by field: what the edit page shows, what an edit / a create
 * writes. (The form <-> entity mapping is `App\Forms\Mapper\RoleFormMapper` / `UserFormMapper`.)
 */
class AdminFormMappingCest
{
    private const string PASSWORD = 'Abcdefgh1234!x';

    public function theRoleEditFormShowsTheName(FunctionalTester $I) : void
    {
        $role = $this->role($I);
        $this->login($I);

        $I->amOnPage('/admin.role.edit/default/' . $role->id);
        $I->seeResponseCodeIs(200);
        $I->dontSeeInSource('id="tracy-bs"');

        $I->assertSame($role->name, $I->grabValueFrom(Locator::find('*', ['id' => 'frm-editForm-name'])));
    }

    public function theRoleEditFormWritesTheName(FunctionalTester $I) : void
    {
        $role = $this->role($I);
        $this->login($I);

        $I->amOnPage('/admin.role.edit/default/' . $role->id);
        $I->submitForm(Locator::find('form', ['id' => 'frm-editForm']), ['name' => $role->name . 'Renamed']);
        $I->seeResponseCodeIs(200);
        $I->dontSeeInSource('id="tracy-bs"');

        $em = $this->em($I);
        $I->assertSame($role->name . 'Renamed', $em->getRepository(RoleEntity::class)->find($role->id)?->name);
    }

    /**
     * Found by this test: the create form has no description, the column is NOT NULL, so every create ended in "Operace se nezdařila".
     */
    public function theRoleCreateFormCreatesRole(FunctionalTester $I) : void
    {
        $this->login($I);
        $name = 'MapRole' . random_int(100000, 999999);

        $I->amOnPage('/admin.role.create/');
        $I->submitForm(Locator::find('form', ['id' => 'frm-createForm']), ['name' => $name]);
        $I->seeResponseCodeIs(200);
        $I->dontSeeInSource('id="tracy-bs"');

        $role = $this->em($I)->getRepository(RoleEntity::class)->findOneBy(['name' => $name]);
        $I->assertNotNull($role, 'The role was not created.');
        $I->trackCreatedEntity(RoleEntity::class, $role->id);
    }

    public function theUserEditFormShowsEveryField(FunctionalTester $I) : void
    {
        $user = $this->user($I, 'show', true);
        $this->login($I);

        $I->amOnPage('/admin.user.edit/default/' . $user->uuid);
        $I->seeResponseCodeIs(200);
        $I->dontSeeInSource('id="tracy-bs"');

        $I->assertSame('MapName', $I->grabValueFrom(Locator::find('*', ['id' => 'frm-userDetails-form-name'])));
        $I->assertSame('MapSurname', $I->grabValueFrom(Locator::find('*', ['id' => 'frm-userDetails-form-surname'])));
        $I->assertSame($user->username, $I->grabValueFrom(Locator::find('*', ['id' => 'frm-userDetails-form-username'])));
        $I->seeCheckboxIsChecked(Locator::find('*', ['id' => 'frm-userDetails-form-isActive']));
        $I->see($user->email, Locator::firstElement('*[data-current-email]'));
        $I->assertSame('', $I->grabValueFrom(Locator::find('*', ['id' => 'frm-userEmail-form-email'])));
    }

    public function theDetailsFormWritesOnlyTheDetails(FunctionalTester $I) : void
    {
        $user = $this->user($I, 'edit', true);
        $oldHash = $user->password;
        $tag = (string) random_int(100000, 999999);
        $this->login($I);

        $I->amOnPage('/admin.user.edit/default/' . $user->uuid);
        $I->submitForm(
            Locator::find('*', ['id' => 'frm-userDetails-form']),
            [
                'name' => 'NewName',
                'surname' => 'NewSurname',
                'username' => 'mapnew' . $tag,
                'isActive' => '1',
            ],
        );
        $I->seeResponseCodeIs(200);
        $I->dontSeeInSource('id="tracy-bs"');

        $em = $this->em($I);
        $saved = $em->getRepository(UserEntity::class)->find($user->id);

        if ($saved === null) {
            $I->fail('The user is gone.');
        }

        $I->assertSame('NewName', $saved->name);
        $I->assertSame('NewSurname', $saved->surname);
        $I->assertSame('mapnew' . $tag, $saved->username);
        $I->assertSame($user->email, $saved->email);
        $I->assertTrue($saved->isActive);
        $I->assertSame($oldHash, $saved->password, 'The details never touch the password.');
        $I->assertNotNull($saved->updatedAt);
    }

    public function theEmailFormChangesTheEmailAndRemembersIt(FunctionalTester $I) : void
    {
        $user = $this->user($I, 'mail', true);
        $newEmail = 'mapmail' . random_int(100000, 999999) . '@example.com';
        $this->login($I);

        $I->amOnPage('/admin.user.edit/default/' . $user->uuid);
        $I->submitForm(Locator::find('*', ['id' => 'frm-userEmail-form']), ['email' => $newEmail]);
        $I->seeResponseCodeIs(200);
        $I->dontSeeInSource('id="tracy-bs"');

        $em = $this->em($I);
        $I->assertSame($newEmail, $em->getRepository(UserEntity::class)->find($user->id)?->email);
        $I->assertSame(
            1,
            $em->getRepository(UserEmailEntity::class)
                ->count(
                    [
                        'user' => $user->id,
                        'email' => $newEmail,
                    ],
                ),
        );
    }

    public function thePasswordFormChangesThePasswordAndRemembersIt(FunctionalTester $I) : void
    {
        $user = $this->user($I, 'pass', true);
        $oldHash = $user->password;
        $this->login($I);

        // posted as the browser does it
        $I->amOnPage('/admin.user.edit/default/' . $user->uuid);
        $I->haveHttpHeader('Sec-Fetch-Site', 'same-origin');
        $I->haveHttpHeader('X-Requested-With', 'XMLHttpRequest');
        $I->sendAjaxPostRequest(
            '/admin.user.edit/default/' . $user->uuid . '?do=userPassword-form-submit',
            [
                'password' => self::PASSWORD . 'N',
                'password2' => self::PASSWORD . 'N',
                'send' => 'x',
            ],
        );
        $I->seeResponseCodeIs(200);
        $I->dontSeeInSource('id="tracy-bs"');

        $em = $this->em($I);
        $saved = $em->getRepository(UserEntity::class)->find($user->id);

        if ($saved === null) {
            $I->fail('The user is gone.');
        }

        $I->assertTrue($saved->isActive, 'The password form never touches the account being active.');
        $I->assertNotSame($oldHash, $saved->password);
        $I->assertTrue($I->grabService(Passwords::class)->verify(self::PASSWORD . 'N', $saved->password));

        $hashes = array_map(
            static fn (UserPasswordEntity $p) : string => $p->password,
            $em->getRepository(UserPasswordEntity::class)->findBy(['user' => $saved->id]),
        );
        $I->assertContains($saved->password, $hashes);
    }

    public function theUserCreateFormCreatesUser(FunctionalTester $I) : void
    {
        $this->login($I);
        $tag = (string) random_int(100000, 999999);

        $I->amOnPage('/admin.user.create/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-createForm']),
            [
                'name' => 'Created',
                'surname' => 'Person',
                'username' => 'mapcreate' . $tag,
                'email' => 'mapcreate' . $tag . '@example.com',
                'password' => self::PASSWORD,
                'password2' => self::PASSWORD,
                'isActive' => '1',
            ],
        );
        $I->seeResponseCodeIs(200);
        $I->dontSeeInSource('id="tracy-bs"');

        $em = $this->em($I);
        $created = $em->getRepository(UserEntity::class)->findOneBy(['username' => 'mapcreate' . $tag]);

        $I->assertNotNull($created, 'The user was not created.');
        $I->trackCreatedEntity(UserEntity::class, $created->id);

        $I->assertSame('Created', $created->name);
        $I->assertSame('Person', $created->surname);
        $I->assertSame('mapcreate' . $tag . '@example.com', $created->email);
        $I->assertTrue($created->isActive);
        $I->assertTrue($I->grabService(Passwords::class)->verify(self::PASSWORD, $created->password));
        $I->assertCount(1, $em->getRepository(UserPasswordEntity::class)->findBy(['user' => $created->id]));
        $I->assertCount(1, $em->getRepository(UserEmailEntity::class)->findBy(['user' => $created->id]));
    }

    private function login(FunctionalTester $I) : void
    {
        $I->amOnPage('/web.user.login/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-loginForm']),
            [
                'username' => 'TestUsername',
                'password' => 'secret',
            ],
        );
        $I->seeResponseCodeIs(200);
    }

    private function em(FunctionalTester $I) : EntityManagerDecorator
    {
        /** @var EntityManagerDecorator $em */
        $em = $I->grabService(EntityManagerDecorator::class);
        $em->clear();

        return $em;
    }

    private function role(FunctionalTester $I) : RoleEntity
    {
        $em = $this->em($I);

        $role = new RoleEntity(new DateTimeImmutable());
        $role->name = 'MapRole' . random_int(100000, 999999);
        $role->description = 'test';
        $em->persist($role);
        $em->flush();
        $I->trackCreatedEntity(RoleEntity::class, $role->id);

        return $role;
    }

    private function user(FunctionalTester $I, string $label, bool $active) : UserEntity
    {
        $em = $this->em($I);
        $tag = $label . random_int(100000, 999999);

        $user = new UserEntity(new DateTimeImmutable());
        $user->language = new DefaultLanguage()->of($em);
        $user->name = 'MapName';
        $user->surname = 'MapSurname';
        $user->username = 'map' . $tag;
        $user->email = 'map' . $tag . '@example.com';
        $user->password = $I->grabService(Passwords::class)->hash(self::PASSWORD);
        $user->isActive = $active;
        $em->persist($user);
        $em->flush();
        $I->trackCreatedEntity(UserEntity::class, $user->id);

        return $user;
    }
}
