<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Entity\MailEntity;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\BuiltInRole;
use App\Model\Enum\CurrentPasswordResult;
use App\Model\Enum\MailType;
use App\Model\Facade\PasswordChangeFacade;
use App\Model\Facade\PasswordResetFacade;
use App\Service\CurrentPasswordCheckService;
use Codeception\Util\Locator;
use Contributte\Translation\Translator;
use Tests\Support\IntegrationTester;

/**
 * The limit of the checks of the current password, the mail about a changed password and the role Admin that stays.
 */
class AccountHardeningCest
{
    public function theCurrentPasswordCannotBeGuessedWithoutEnd(IntegrationTester $I) : void
    {
        $user = $I->createUser('inguess');
        $check = $I->grabService(CurrentPasswordCheckService::class);

        // the right one ends the counting
        for ($i = 0; $i < 4; $i++) {
            $I->assertSame(CurrentPasswordResult::Wrong, $check->check($user, 'wrong'));
        }

        $I->assertSame(CurrentPasswordResult::Correct, $check->check($user, IntegrationTester::PASSWORD));

        for ($i = 0; $i < 5; $i++) {
            $I->assertSame(CurrentPasswordResult::Wrong, $check->check($user, 'wrong'));
        }

        $I->assertSame(CurrentPasswordResult::Blocked, $check->check($user, IntegrationTester::PASSWORD));
    }

    public function theFormsOfTheAccountShareTheLimit(IntegrationTester $I) : void
    {
        $user = $I->createUser('inguessforms');
        $I->login($user->username, IntegrationTester::PASSWORD);
        $wrong = [
            'currentPassword' => 'Wrong-Password-123',
            'password' => 'Another-Password-123',
            'password2' => 'Another-Password-123',
        ];

        for ($i = 0; $i < 5; $i++) {
            $I->amOnPage('/web.user.change-password/');
            $I->submitForm(Locator::find('form', ['id' => 'frm-changePasswordForm']), $wrong);
        }

        $I->amOnPage('/web.user.delete-account/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-deleteForm']),
            [
                'currentPassword' => IntegrationTester::PASSWORD,
                'confirm' => true,
            ],
        );
        $I->see('Příliš mnoho nesprávných pokusů');
        $I->assertNotNull($I->reload(UserEntity::class, $user->id));
    }

    public function theOwnerIsToldAboutNewPassword(IntegrationTester $I) : void
    {
        $user = $I->createUser('inpwmail');
        $mails = static function () use ($I, $user) : int {
            return $I->em()
                ->getRepository(MailEntity::class)
                ->count(
                    [
                        'emailTo' => $user->email,
                        'type' => MailType::PasswordChanged,
                    ],
                );
        };

        $I->grabService(PasswordChangeFacade::class)->change($user, 'Changed-Password-123');
        $I->assertSame(1, $mails());

        $I->createPasswordRequest($user, 'reset-secret');
        $I->grabService(PasswordResetFacade::class)->reset((string) $user->id, 'reset-secret', 'Reset-Password-12345');
        $I->assertSame(2, $mails());

        $I->loginAsAdmin();
        $I->amOnPage('/admin.user.edit/default/' . $user->uuid->toString());
        $I->submitForm(
            Locator::find('*', ['id' => 'frm-userPassword-form']),
            [
                'password' => 'Admin-Password-12345',
                'password2' => 'Admin-Password-12345',
            ],
        );
        $I->assertSame(3, $mails());
    }

    public function theRoleAdminCannotBeDeletedOrRenamed(IntegrationTester $I) : void
    {
        $role = $I->em()->getRepository(RoleEntity::class)->findOneBy(['name' => BuiltInRole::Admin->value]);
        $I->assertNotNull($role);

        $I->loginAsAdmin();
        $I->seePageIsRefused('/admin.role.list/?grid-id=' . $role->id . '&grid-__key=delete&grid-__id=' . $role->id . '&do=grid-actionCallback', 403);

        $I->amOnPage('/admin.role.edit/default/' . $role->id);
        $I->submitForm(Locator::find('form', ['id' => 'frm-editForm']), ['name' => 'Renamed']);
        $I->see('Roli Admin nelze přejmenovat');
        $I->dontSee($I->grabService(Translator::class)->translate('admin-role-edit.form.submit.success', ['name' => 'Renamed']));
        $I->assertSame(BuiltInRole::Admin->value, $I->reload(RoleEntity::class, $role->id)?->name);
    }

    public function theQuickEditOfTheListCannotDeactivateTheLastAdministrator(IntegrationTester $I) : void
    {
        $admin = $I->em()->getRepository(UserEntity::class)->findOneByUsername('TestUsername');
        $I->assertNotNull($admin);

        $I->loginAsAdmin();
        $I->amOnPage('/admin.user.list/');
        $I->em()->getConnection()->beginTransaction();

        try {
            $I->haveHttpHeader('Sec-Fetch-Site', 'same-origin');
            $I->haveHttpHeader('X-Requested-With', 'XMLHttpRequest');
            $I->sendAjaxPostRequest(
                '/admin.user.list/?do=grid-filter-submit',
                [
                    'inline_edit' => [
                        '_id' => (string) $admin->uuid,
                        '_primary_where_column' => 'uuid',
                        'name' => 'Changed',
                        'surname' => 'Name',
                        'username' => $admin->username,
                        'isActive' => '0',
                        'submit' => 'x',
                    ],
                    'perPage' => '20',
                ],
            );

            $I->see('Poslední aktivní správce musí zůstat aktivní');
            $I->dontSee($I->grabService(Translator::class)->translate('admin-user-list.edit.success', ['username' => $admin->username]));
            $reloaded = $I->reload(UserEntity::class, $admin->id);
            $I->assertNotNull($reloaded);
            $I->assertTrue($reloaded->isActive);
            $I->assertNotSame('Changed', $reloaded->name, 'A refused quick edit saved the other fields.');
        } finally {
            $I->em()->getConnection()->rollBack();
            $I->em()->clear();
        }
    }

    public function theLastAdministratorCannotDeactivateOrDemoteHimself(IntegrationTester $I) : void
    {
        $admin = $I->em()->getRepository(UserEntity::class)->findOneByUsername('TestUsername');
        $role = $I->em()->getRepository(RoleEntity::class)->findOneBy(['name' => BuiltInRole::Admin->value]);
        $I->assertNotNull($admin);
        $I->assertNotNull($role);

        $I->loginAsAdmin();
        // the account of all tests: whatever goes wrong here is rolled back
        $I->em()->getConnection()->beginTransaction();

        try {
            $url = '/admin.user.edit/default/' . $admin->uuid->toString();

            $I->amOnPage($url);
            $I->uncheckOption(Locator::find('*', ['id' => 'frm-userDetails-form-isActive']));
            $I->submitForm(Locator::find('*', ['id' => 'frm-userDetails-form']), ['isActive' => false]);
            $I->see('Poslední aktivní správce musí zůstat aktivní');
            $I->dontSee($I->grabService(Translator::class)->translate('admin-user-edit.form.submit.success', ['username' => $admin->username]));

            $I->amOnPage(
                $url . '?' . http_build_query(
                    [
                        'rolesGrid-__id' => $role->id,
                        'rolesGrid-__key' => 'deleteRole',
                        'do' => 'rolesGrid-actionCallback',
                    ],
                ),
            );
            $I->see('Poslední aktivní správce musí zůstat aktivní');

            $reloaded = $I->reload(UserEntity::class, $admin->id);
            $I->assertNotNull($reloaded);
            $I->assertTrue($reloaded->isActive);
            $I->assertContains(BuiltInRole::Admin->value, array_map(static fn (RoleEntity $r) : string => $r->name, $reloaded->roles->toArray()));
        } finally {
            $I->em()->getConnection()->rollBack();
            $I->em()->clear();
        }
    }
}
