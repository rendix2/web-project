<?php declare(strict_types=1);

namespace Tests\Security\Authorization;

use App\Model\Entity\UserEntity;
use App\Model\Enum\BuiltInRole;
use Codeception\Util\Locator;
use Contributte\Translation\Translator;
use Tests\Support\SecurityTester;

/**
 * An administrator who changes their OWN password or e-mail in the administration must know the current password: a session left
 * open must not be enough to take the account over (decided by the user 2026-12-25). For another account nothing is asked.
 */
class OwnCredentialsNeedTheCurrentPasswordCest
{
    public function theOwnPasswordIsNotChangedWithoutTheCurrentOne(SecurityTester $I) : void
    {
        $admin = $this->signedInAdministrator($I);
        $hash = $admin->password;
        $url = '/admin.user.edit/default/' . $admin->uuid;
        $values = [
            'password' => SecurityTester::PASSWORD . 'N',
            'password2' => SecurityTester::PASSWORD . 'N',
        ];
        $currents = ['', 'Wrong-password-1'];

        foreach ($currents as $current) {
            $I->amOnPage($url);
            $I->submitForm(Locator::find('form', ['id' => 'frm-userPassword-form']), $values + ['currentPassword' => $current]);
            $I->assertSame($hash, $this->reload($I, $admin)->password);
            $key = $current === '' ? 'required' : 'notMatch';
            $I->see($I->grabService(Translator::class)->translate('admin-user-edit.form.currentPassword.' . $key));
        }

        $I->amOnPage($url);
        $I->submitForm(Locator::find('form', ['id' => 'frm-userPassword-form']), $values + ['currentPassword' => SecurityTester::PASSWORD]);
        $I->assertNotSame($hash, $this->reload($I, $admin)->password);
    }

    public function theOwnEmailIsNotChangedWithoutTheCurrentPassword(SecurityTester $I) : void
    {
        $admin = $this->signedInAdministrator($I);
        $email = $admin->email;
        $new = 'new.' . $email;
        $url = '/admin.user.edit/default/' . $admin->uuid;
        $currents = ['', 'Wrong-password-1'];

        foreach ($currents as $current) {
            $I->amOnPage($url);
            $I->submitForm(
                Locator::find('form', ['id' => 'frm-userEmail-form']),
                [
                    'email' => $new,
                    'currentPassword' => $current,
                ],
            );
            $I->assertSame($email, $this->reload($I, $admin)->email);
        }

        $I->amOnPage($url);
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-userEmail-form']),
            [
                'email' => $new,
                'currentPassword' => SecurityTester::PASSWORD,
            ],
        );
        $I->assertSame($new, $this->reload($I, $admin)->email);
    }

    public function anotherAccountAsksForNoPassword(SecurityTester $I) : void
    {
        $this->signedInAdministrator($I);
        $other = $I->createUser('ownpwother');
        $I->amOnPage('/admin.user.edit/default/' . $other->uuid);

        $I->dontSeeElement(Locator::find('input', ['name' => 'currentPassword']));
    }

    private function signedInAdministrator(SecurityTester $I) : UserEntity
    {
        $admin = $I->createUser('ownpwadmin', true, BuiltInRole::Admin->value);
        $I->login($admin->username, SecurityTester::PASSWORD);

        return $admin;
    }

    private function reload(SecurityTester $I, UserEntity $user) : UserEntity
    {
        $I->em()->clear();
        $stored = $I->em()->getRepository(UserEntity::class)->find($user->id);
        $I->assertNotNull($stored);

        return $stored;
    }
}
