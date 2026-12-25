<?php declare(strict_types=1);

namespace Tests\Functional;

use App\Core\AutoLoginAuthenticator;
use App\Database\EntityManagerDecorator;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use Codeception\Util\Locator;
use DateTimeImmutable;
use Nette\Security\Passwords;
use Tests\Support\Data\DefaultLanguage;
use Tests\Support\FunctionalTester;

/**
 * A new password signs out every other device (a stolen session must not survive it) and says why; the device that changed it
 * stays signed in. A "device" is the pair of cookies of the browser.
 */
class PasswordChangeSignsOutOtherDevicesCest
{
    private const string OLD = 'Abcdefgh1234!x';

    private const string NEW = 'Zyxwvuts9876!q';

    private const string REASON = 'protože se změnilo heslo';

    private const string SIGNED_IN = 'Odhlásit se';

    public function theOtherDeviceIsSignedOutAndThisOneStays(FunctionalTester $I) : void
    {
        $user = $this->createUser($I);

        $other = $this->signIn($I, $user, true);
        $this->forgetCookies($I);
        $here = $this->signIn($I, $user, true);

        $this->changePassword($I);
        $I->see('Na ostatních zařízeních jste odhlášeni');

        // this device: the session goes on, and after closing the browser the new "stay logged in" token works
        $I->amOnPage('/web.user.edit/');
        $I->see(self::SIGNED_IN);
        $I->dontSee(self::REASON);
        $I->assertNotSame($here['autoLogin'], $I->grabCookie(AutoLoginAuthenticator::COOKIE_NAME));
        $I->resetCookie('PHPSESSID');
        $I->amOnPage('/web.user.edit/');
        $I->see(self::SIGNED_IN);

        // the other device
        $this->useCookies($I, $other);
        $I->amOnPage('/web.user.edit/');
        $I->seeInCurrentUrl('/web.user.login/');
        $I->see(self::REASON);
        $I->dontSee(self::SIGNED_IN);

        // told once, and its old token does not bring it back
        $I->amOnPage('/web.user.login/');
        $I->dontSee(self::REASON);
        $I->dontSee(self::SIGNED_IN);
    }

    public function signingTheOthersOutEndsSessionsWithoutStayLoggedInToo(FunctionalTester $I) : void
    {
        $user = $this->createUser($I);

        $other = $this->signIn($I, $user, false);
        $this->forgetCookies($I);
        $this->signIn($I, $user, false);

        $I->amOnPage('/web.user.devices/');
        $I->submitForm(Locator::find('form', ['id' => 'frm-signOutOthersForm']), []);

        // this session goes on
        $I->amOnPage('/web.user.edit/');
        $I->see(self::SIGNED_IN);

        $this->useCookies($I, $other);
        $I->amOnPage('/web.user.edit/');
        $I->seeInCurrentUrl('/web.user.login/');
        $I->dontSee(self::SIGNED_IN);
    }

    public function thePasswordChangedElsewhereEndsTheSessionEvenInTheAdministration(FunctionalTester $I) : void
    {
        $user = $this->createUser($I);
        $this->signIn($I, $user, false);

        $this->em($I)->clear();
        $stored = $this->em($I)->getRepository(UserEntity::class)->find($user->id);
        $I->assertNotNull($stored);
        $stored->password = $I->grabService(Passwords::class)->hash(self::NEW);
        $this->em($I)->flush();

        $I->amOnPage('/admin.user.list/');

        $I->seeInCurrentUrl('/web.user.login/');
        $I->see(self::REASON);
    }

    public function theAdminChangingTheOwnPasswordInTheAdministrationStays(FunctionalTester $I) : void
    {
        $admin = $this->createUser($I);
        $role = $this->em($I)->getRepository(RoleEntity::class)->findOneBy(['name' => 'Admin']);
        $I->assertNotNull($role, 'The fixture role Admin is missing.');
        $admin->addRoleEntity($role);
        $this->em($I)->flush();

        $this->signIn($I, $admin, false);
        $I->amOnPage('/admin.user.edit/default/' . $admin->uuid->toString());
        $I->submitForm(
            Locator::find('*', ['id' => 'frm-userPassword-form']),
            [
                'password' => self::NEW,
                'password2' => self::NEW,
                'currentPassword' => self::OLD,
            ],
        );
        $I->seeResponseCodeIs(200);

        $I->amOnPage('/admin.user.list/');
        $I->seeResponseCodeIs(200);
        $I->seeInCurrentUrl('/admin.user.list/');
        $I->amOnPage('/web.user.edit/');
        $I->see(self::SIGNED_IN);
        $I->dontSee(self::REASON);

        $this->em($I)->clear();
        $stored = $this->em($I)->getRepository(UserEntity::class)->find($admin->id);
        $I->assertNotNull($stored);
        $I->assertTrue($I->grabService(Passwords::class)->verify(self::NEW, $stored->password), 'The password was not changed.');
    }

    private function createUser(FunctionalTester $I) : UserEntity
    {
        $tag = 'devices' . random_int(100000, 999999);

        $user = new UserEntity(new DateTimeImmutable());
        $user->language = new DefaultLanguage()->of($this->em($I));
        $user->name = 'Two';
        $user->surname = 'Devices';
        $user->username = $tag;
        $user->email = $tag . '@example.com';
        $user->password = $I->grabService(Passwords::class)->hash(self::OLD);
        $user->isActive = true;

        $this->em($I)->persist($user);
        $this->em($I)->flush();
        $I->trackCreatedEntity(UserEntity::class, $user->id);

        return $user;
    }

    /**
     * @return array{session: string, autoLogin: string} the cookies of the device
     */
    private function signIn(FunctionalTester $I, UserEntity $user, bool $stayLoggedIn) : array
    {
        $I->amOnPage('/web.user.login/');

        if ($stayLoggedIn) {
            $I->checkOption(Locator::find('*', ['id' => 'frm-loginForm-stayLoggedIn']));
        }

        $I->submitForm(
            Locator::find('form', ['id' => 'frm-loginForm']),
            [
                'username' => $user->username,
                'password' => self::OLD,
            ],
        );
        $I->see(self::SIGNED_IN);

        $session = $I->grabCookie('PHPSESSID');
        $autoLogin = $stayLoggedIn ? $I->grabCookie(AutoLoginAuthenticator::COOKIE_NAME) : '';
        $I->assertIsString($session);
        $I->assertIsString($autoLogin);

        return [
            'session' => $session,
            'autoLogin' => $autoLogin,
        ];
    }

    private function forgetCookies(FunctionalTester $I) : void
    {
        $I->resetCookie('PHPSESSID');
        $I->resetCookie(AutoLoginAuthenticator::COOKIE_NAME);
    }

    /**
     * @param array{session: string, autoLogin: string} $device
     */
    private function useCookies(FunctionalTester $I, array $device) : void
    {
        $this->forgetCookies($I);
        // the domain and path of the cookies of the server: otherwise the new session id it sends would live BESIDE the set one
        $where = [
            'domain' => 'web-project-web-test',
            'path' => '/',
        ];
        $I->setCookie('PHPSESSID', $device['session'], $where);
        $I->setCookie(AutoLoginAuthenticator::COOKIE_NAME, $device['autoLogin'], $where);
    }

    private function changePassword(FunctionalTester $I) : void
    {
        $I->amOnPage('/web.user.change-password/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-changePasswordForm']),
            [
                'currentPassword' => self::OLD,
                'password' => self::NEW,
                'password2' => self::NEW,
            ],
        );
        $I->seeResponseCodeIs(200);
    }

    private function em(FunctionalTester $I) : EntityManagerDecorator
    {
        return $I->grabService(EntityManagerDecorator::class);
    }
}
