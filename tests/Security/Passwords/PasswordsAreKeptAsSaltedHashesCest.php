<?php declare(strict_types=1);

namespace Tests\Security\Passwords;

use App\Model\Entity\UserPasswordEntity;
use App\Service\UserPasswordService;
use Codeception\Util\Locator;
use Nette\Security\Passwords;
use Tests\Support\SecurityTester;

/**
 * A password is kept as a salted hash of Nette\Security\Passwords and nowhere as the text the person typed: not in the table of the
 * users, not in the history of the passwords, and not on the page the person gets back. An outdated hash is made again at the
 * sign in (UserPasswordService::rehashIfNeeded).
 */
class PasswordsAreKeptAsSaltedHashesCest
{
    private const string PLAIN = 'Plain-Secret-Passw0rd-Marker';

    public function theTableOfUsersHoldsHashNotPassword(SecurityTester $I) : void
    {
        $user = $I->createUser('pwhash');
        $I->grabService(UserPasswordService::class)->apply($user, self::PLAIN);
        $I->em()->flush();

        $stored = $I->em()->getConnection()->fetchOne('select password from users where id = ?', [$user->id]);
        $I->assertIsString($stored);
        $I->assertNotSame(self::PLAIN, $stored);
        $I->assertStringNotContainsString(self::PLAIN, $stored);
        $I->assertMatchesRegularExpression('~^\$(2y\$\d{2}|argon2id?)\$~', $stored, 'The password is not a bcrypt / argon2 hash.');
        $I->assertTrue($I->grabService(Passwords::class)->verify(self::PLAIN, $stored));
    }

    public function theSamePasswordGetsAnotherHashEveryTime(SecurityTester $I) : void
    {
        $first = $I->createUser('pwsaltone');
        $second = $I->createUser('pwsalttwo');
        $service = $I->grabService(UserPasswordService::class);
        $service->apply($first, self::PLAIN);
        $service->apply($second, self::PLAIN);

        $I->assertNotSame($first->password, $second->password, 'The same password has the same hash: there is no salt.');
    }

    public function theHistoryKeepsHashesToo(SecurityTester $I) : void
    {
        $user = $I->createUser('pwhistory');
        $I->grabService(UserPasswordService::class)->apply($user, self::PLAIN);
        $I->em()->flush();

        $history = $I->em()->getRepository(UserPasswordEntity::class)->findBy(['user' => $user]);
        $I->assertNotSame([], $history);

        foreach ($history as $row) {
            $I->assertStringNotContainsString(self::PLAIN, $row->password);
            $I->assertStringStartsWith('$', $row->password);
        }
    }

    public function aHashOfOutdatedSettingsIsMadeAgainAtTheSignIn(SecurityTester $I) : void
    {
        $user = $I->createUser('pwrehash');
        $user->password = password_hash(self::PLAIN, PASSWORD_BCRYPT, ['cost' => 4]);
        $I->em()->flush();

        $changed = $I->grabService(UserPasswordService::class)->rehashIfNeeded($user, self::PLAIN);

        $I->assertTrue($changed);
        $I->assertNotSame(4, password_get_info($user->password)['options']['cost'] ?? null);
        $I->assertTrue($I->grabService(Passwords::class)->verify(self::PLAIN, $user->password));
    }

    public function aFailedLoginPageDoesNotRepeatThePassword(SecurityTester $I) : void
    {
        $user = $I->createUser('pwecho');

        $I->amOnPage('/web.user.login/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-loginForm']),
            [
                'username' => $user->username,
                'password' => self::PLAIN,
            ],
        );

        $I->dontSee(self::PLAIN);
        $I->assertStringNotContainsString(self::PLAIN, $I->grabPageSource());
    }
}
