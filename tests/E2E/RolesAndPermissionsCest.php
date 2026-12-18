<?php declare(strict_types=1);

namespace Tests\E2E;

use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\BuiltInRole;
use Codeception\Util\Locator;
use Tests\Support\E2ETester;

/**
 * Way 9: an administrator creates a role and gives it to a user and takes it away; the role Admin stays as it is; a user without the permission
 * is refused and a visitor lands on the page he asked for after the sign in.
 */
class RolesAndPermissionsCest
{
    /** @var list<string> the names of the roles this test made */
    private array $roles;

    public function _before(E2ETester $I) : void
    {
        $this->roles = [];
    }

    public function _after(E2ETester $I) : void
    {
        if ($this->roles === []) {
            return;
        }

        // the roles are not cleaned by CleanupTestData (the link to a user goes with the role: ON DELETE CASCADE)
        $I->em()
            ->createQueryBuilder()
            ->delete(RoleEntity::class, '_role')
            ->where('_role.name IN (:names)')
            ->setParameter('names', $this->roles)
            ->getQuery()
            ->execute();
    }

    public function theAdministratorCreatesRoleAndGivesItToUser(E2ETester $I) : void
    {
        $name = 'E2ERole' . random_int(100000, 999999);
        $this->roles[] = $name;
        $user = $I->createUser('e2erole');
        $other = $I->createUser('e2eroleother');
        $rolesBefore = $this->roleNames($I, $user->id);
        $otherBefore = $this->roleNames($I, $other->id);

        $I->signInInBrowser('TestUsername', 'secret');
        $I->amOnPage('/admin.role.create/');
        $I->fillField('name', $name);
        $I->click(Locator::find('button', ['name' => 'send']));
        $I->waitForMessage('Role ' . $name . ' úspěšně vytvořena');

        $roles = $I->em()->getRepository(RoleEntity::class)->findBy(['name' => $name]);
        $I->assertCount(1, $roles);
        $role = $roles[0];

        // the role is given on the page of the user: the grid row of the role has the action "add"
        $I->amOnPage('/admin.user.edit/default/' . $user->uuid->toString());
        $row = Locator::find('tr', ['data-id' => (string) $role->id]);
        $I->waitForElement($row, 10);
        $I->click('Přidat roli', $row);
        $I->waitForMessage('Role byla přidána');

        $expected = [...$rolesBefore, $name];
        sort($expected);
        $I->assertSame($expected, $this->roleNames($I, $user->id));
        $I->assertSame($otherBefore, $this->roleNames($I, $other->id));

        // and taken away again
        $I->click('Odebrat roli', $row);
        $I->waitForMessage('Role byla odebrána');
        $I->assertSame($rolesBefore, $this->roleNames($I, $user->id));
    }

    public function theRoleAdminCannotBeRenamedOrDeleted(E2ETester $I) : void
    {
        $admin = $I->em()->getRepository(RoleEntity::class)->findOneBy(['name' => BuiltInRole::Admin->value]);
        $I->assertNotNull($admin);

        $I->signInInBrowser('TestUsername', 'secret');

        // the list offers neither the deletion nor the inline edit of it (the actions are icons: their addresses name the row), and does offer
        // both for the role Normal, so the check is not an empty one
        $I->amOnPage('/admin.role.list/');
        $I->waitForElement(Locator::find('tr', ['data-id' => (string) $admin->id]), 10);
        $normal = $I->em()->getRepository(RoleEntity::class)->findOneBy(['name' => BuiltInRole::Normal->value]);
        $I->assertNotNull($normal);
        $deletes = $I->grabMultiple(Locator::find('a', ['title' => 'Smazat roli']), 'href');
        $edits = $I->grabMultiple(Locator::find('a', ['title' => 'Inline editovat roli']), 'href');
        $I->assertContains('/admin.role.list/?grid-__id=' . $normal->id . '&grid-__key=delete&do=grid-actionCallback', $deletes);
        $I->assertContains('/admin.role.list/?grid-id=' . $normal->id . '&do=grid-inlineEdit', $edits);
        $I->assertNotContains('/admin.role.list/?grid-__id=' . $admin->id . '&grid-__key=delete&do=grid-actionCallback', $deletes);
        $I->assertNotContains('/admin.role.list/?grid-id=' . $admin->id . '&do=grid-inlineEdit', $edits);

        // renaming on its page is refused with the reason
        $I->amOnPage('/admin.role.edit/default/' . $admin->id);
        $I->fillField('name', 'NotAdmin' . random_int(100000, 999999));
        $I->click(Locator::find('button', ['name' => 'send']));
        $I->waitForMessage('Roli Admin nelze přejmenovat.');

        $I->assertSame(BuiltInRole::Admin->value, $I->reload(RoleEntity::class, $admin->id)?->name);
    }

    public function aUserWithoutThePermissionIsRefused(E2ETester $I) : void
    {
        $user = $I->createUser('e2enoperm');

        $I->signInInBrowser($user->username, E2ETester::PASSWORD);
        $I->amOnPage('/admin.user.list/');
        // the dev environment (the one the tests run against) shows the refusal as the page of Tracy; the error page says "Přístup odepřen"
        $I->seeInTitle('BadRequestException: Forbidden #403');
        $I->dontSee('Seznam uživatelů');
    }

    public function aVisitorComesBackToThePageHeAskedFor(E2ETester $I) : void
    {
        $I->amOnPage('/admin.user.list/');
        $I->seeElement(Locator::find('form', ['id' => 'frm-loginForm']));
        $I->fillField('username', 'TestUsername');
        $I->fillField('password', 'secret');
        $I->click(Locator::find('button', ['name' => 'login']));
        $I->waitForMessage('Seznam uživatelů');
        $I->seeInCurrentUrl('/admin.user.list/');
    }

    /**
     * @return list<string>
     */
    private function roleNames(E2ETester $I, int $userId) : array
    {
        $I->em()->clear();
        $user = $I->em()->getRepository(UserEntity::class)->find($userId);
        $I->assertNotNull($user);
        $names = [];
        $roles = $user->roles->toArray();

        foreach ($roles as $role) {
            $names[] = $role->name;
        }

        sort($names);

        return $names;
    }
}
