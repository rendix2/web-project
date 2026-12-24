<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use DateTimeImmutable;
use Nette\Utils\Random;
use Tests\Support\IntegrationTester;

/**
 * A quick edit that is not valid saves nothing and says why (UI/Grid/SecuredDatagrid::filterSucceeded), a valid one only says it was saved.
 */
class GridInlineEditErrorsCest
{
    public function anInvalidUserRowSaysWhyAndSavesNothing(IntegrationTester $I) : void
    {
        $user = $I->createUser('rowerrors');
        $I->loginAsAdmin();
        $I->amOnPage('/admin.user.list/');

        $this->submit(
            $I,
            '/admin.user.list/',
            [
                '_id' => (string) $user->uuid,
                '_primary_where_column' => 'uuid',
                'name' => '',
                'surname' => str_repeat('a', 513),
                'username' => 'TestUsername',
                'isActive' => '1',
            ],
        );

        $I->see('Jméno: Toto pole je povinné.');
        $I->see('Příjmení: Text může mít nejvýše 512 znaků.');
        $I->see('Uživatelské jméno: ');
        $I->dontSee('byl upraven');

        $saved = $I->reload(UserEntity::class, $user->id);
        $I->assertNotNull($saved);
        $I->assertSame($user->name, $saved->name);
        $I->assertSame($user->username, $saved->username);
    }

    public function anInvalidRoleRowSaysWhy(IntegrationTester $I) : void
    {
        $role = new RoleEntity(new DateTimeImmutable());
        $role->name = 'RowErrors' . Random::generate(8, '0-9a-f');
        $role->description = 'a role of the test';
        $I->em()->persist($role);
        $I->em()->flush();
        $I->loginAsAdmin();
        $I->amOnPage('/admin.role.list/');

        $this->submit(
            $I,
            '/admin.role.list/',
            [
                '_id' => (string) $role->id,
                '_primary_where_column' => 'id',
                'name' => '',
            ],
        );

        $I->see(': Toto pole je povinné.');
        $I->assertSame($role->name, $I->reload(RoleEntity::class, $role->id)?->name);
    }

    public function aValidRowOnlySaysItWasSaved(IntegrationTester $I) : void
    {
        $user = $I->createUser('rowvalid');
        $I->loginAsAdmin();
        $I->amOnPage('/admin.user.list/');

        $this->submit(
            $I,
            '/admin.user.list/',
            [
                '_id' => (string) $user->uuid,
                '_primary_where_column' => 'uuid',
                'name' => 'Valid',
                'surname' => 'Row',
                'username' => $user->username,
                'isActive' => '1',
            ],
        );

        $I->see('byl upraven');
        $I->dontSee('Toto pole je povinné.');
        $I->assertSame('Valid', $I->reload(UserEntity::class, $user->id)?->name);
    }

    /**
     * @param array<string, string> $row
     */
    private function submit(IntegrationTester $I, string $list, array $row) : void
    {
        $I->haveHttpHeader('Sec-Fetch-Site', 'same-origin');
        $I->haveHttpHeader('X-Requested-With', 'XMLHttpRequest');
        $I->sendAjaxPostRequest(
            $list . '?do=grid-filter-submit',
            [
                'inline_edit' => $row + ['submit' => 'x'],
                'perPage' => '20',
            ],
        );
    }
}
