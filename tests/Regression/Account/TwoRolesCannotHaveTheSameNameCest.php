<?php declare(strict_types=1);

namespace Tests\Regression\Account;

use App\Model\Entity\RoleEntity;
use App\Model\Enum\BuiltInRole;
use Codeception\Util\Locator;
use Tests\Support\RegressionTester;

/**
 * Symptom: two roles of the same name could be made, nothing on a page told which one an account had.
 * Cause: only the role Admin had a unique name.
 * Fix: a unique index on the lower case name of a role, and the form says that the name is taken.
 * Found: 2026-12-25
 * Fails without the fix: the second role of the same name is saved.
 */
class TwoRolesCannotHaveTheSameNameCest
{
    public function theSecondRoleOfTheNameIsRefused(RegressionTester $I) : void
    {
        $admin = $I->createUser('rolenameadmin', true, BuiltInRole::Admin->value);
        $I->login($admin->username, RegressionTester::PASSWORD);
        $name = 'Editor' . random_int(100000, 999999);
        $form = Locator::find('form', ['id' => 'frm-createForm']);

        $I->amOnPage('/admin.role.create/');
        $I->submitForm($form, ['name' => $name]);
        $role = $I->em()->getRepository(RoleEntity::class)->findOneBy(['name' => $name]);
        $I->assertNotNull($role);
        $I->trackCreatedEntity(RoleEntity::class, $role->id);

        $I->amOnPage('/admin.role.create/');
        $I->submitForm($form, ['name' => strtolower($name)]);
        $I->see('Role už existuje');
        $I->em()->clear();
        $I->assertNull($I->em()->getRepository(RoleEntity::class)->findOneBy(['name' => strtolower($name)]));
    }
}
