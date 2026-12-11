<?php declare(strict_types=1);

namespace Tests\E2E;

use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use Codeception\Util\Locator;
use DateTimeImmutable;
use Facebook\WebDriver\WebDriverKeys;
use Tests\Support\E2ETester;

/**
 * Way 12: the grids of the administration in a real browser (the JavaScript the Functional tests never run): the text filter, the inline edit
 * and the deletion behind the confirmation.
 */
class AdministrationGridsCest
{
    /** @var list<string> the names of the roles this test made or renamed */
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

        $I->em()
            ->createQueryBuilder()
            ->delete(RoleEntity::class, '_role')
            ->where('_role.name IN (:names)')
            ->setParameter('names', $this->roles)
            ->getQuery()
            ->execute();
    }

    public function theUserFilterFindsTheTypedText(E2ETester $I) : void
    {
        $needle = 'e2efilter' . random_int(100000, 999999);
        $found = $I->createUser($needle);
        $other = $I->createUser('e2enotfound');

        $I->signInInBrowser('TestUsername', 'secret');
        $I->amOnPage('/admin.user.list/');
        $I->waitForElement(Locator::firstElement('table > tbody > tr'), 10);

        $filter = Locator::find('input', ['name' => 'filter[username]']);
        $I->fillField($filter, $needle);
        $I->pressKey($filter, WebDriverKeys::ENTER);

        // ajax: exactly ONE row stays, the one of the typed text (the user list is paginated: the others are not on this page by chance)
        $details = Locator::find('a', ['title' => 'Detail Uživatele']);
        $I->waitUntil(fn () : bool => count($I->grabMultiple($details, 'href')) === 1, 'the list has one row');
        $I->assertSame(['/admin.user.edit/default/' . $found->uuid->toString()], $I->grabMultiple($details, 'href'));
        $I->assertNotNull($I->reload(UserEntity::class, $other->id));
    }

    public function aRoleIsRenamedInline(E2ETester $I) : void
    {
        $old = 'E2EInlineOld' . random_int(100000, 999999);
        $new = 'E2EInlineNew' . random_int(100000, 999999);
        $this->roles = [$old, $new];
        $role = $this->makeRole($I, $old);
        $keptName = 'E2EInlineKeep' . random_int(100000, 999999);
        $this->roles[] = $keptName;
        $bystander = $this->makeRole($I, $keptName);

        $I->signInInBrowser('TestUsername', 'secret');
        $I->amOnPage('/admin.role.list/');
        $row = Locator::find('tr', ['data-id' => (string) $role->id]);
        $I->waitForElement($row, 10);

        $I->click(Locator::find('a', ['href' => '/admin.role.list/?grid-id=' . $role->id . '&do=grid-inlineEdit']));
        $input = Locator::find('input', ['name' => 'inline_edit[name]']);
        $I->waitForElement($input, 10);
        $I->fillField($input, $new);
        $I->click(Locator::find('input', ['name' => 'inline_edit[submit]']));

        $I->waitUntil(fn () : bool => $I->reload(RoleEntity::class, $role->id)?->name === $new, 'the role is renamed');
        $I->assertNotNull($I->reload(RoleEntity::class, $bystander->id));
        $I->assertNotSame($new, $I->reload(RoleEntity::class, $bystander->id)->name);
    }

    public function aRoleIsDeletedAfterTheConfirmation(E2ETester $I) : void
    {
        $name = 'E2EDelete' . random_int(100000, 999999);
        $this->roles = [$name];
        $role = $this->makeRole($I, $name);
        $keptName = 'E2EDeleteKeep' . random_int(100000, 999999);
        $this->roles[] = $keptName;
        $kept = $this->makeRole($I, $keptName);

        $I->signInInBrowser('TestUsername', 'secret');
        $I->amOnPage('/admin.role.list/');
        $I->waitForElement(Locator::find('tr', ['data-id' => (string) $role->id]), 10);
        $delete = Locator::find('a', ['href' => '/admin.role.list/?grid-__id=' . $role->id . '&grid-__key=delete&do=grid-actionCallback']);

        // a dismissed confirmation deletes nothing
        $I->click($delete);
        $I->seeInPopup('Opravdu chcete smazat roli ' . $name . '?');
        $I->cancelPopup();
        $I->assertNotNull($I->reload(RoleEntity::class, $role->id));

        $I->click($delete);
        $I->acceptPopup();
        $I->waitForMessage('Role ' . $name . ' byla smazána');

        $I->assertNull($I->reload(RoleEntity::class, $role->id));
        $I->assertNotNull($I->reload(RoleEntity::class, $kept->id));
    }

    private function makeRole(E2ETester $I, string $name) : RoleEntity
    {
        $role = new RoleEntity(new DateTimeImmutable());
        $role->name = $name;
        $role->description = 'E2E';
        $I->em()->persist($role);
        $I->em()->flush();

        return $role;
    }
}
