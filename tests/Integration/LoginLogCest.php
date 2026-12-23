<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Entity\UserEntity;
use App\Model\Entity\UserLoginAttemptEntity;
use App\Model\Entity\UserLoginEntity;
use App\Model\Enum\LoginMethod;
use Codeception\Util\Locator;
use DateTimeImmutable;
use Nette\Utils\Strings;
use Tests\Support\IntegrationTester;

/**
 * Every successful sign in is recorded, a refused one is not (those are UserLoginAttemptEntity).
 */
class LoginLogCest
{
    public function aSuccessfulSignInIsRecorded(IntegrationTester $I) : void
    {
        $user = $I->createUser('inloginlog');

        $I->login($user->username, IntegrationTester::PASSWORD);

        $logins = $I->em()->getRepository(UserLoginEntity::class)->findBy(['user' => $user->id]);
        $I->assertCount(1, $logins);
        $I->assertSame(LoginMethod::Password, $logins[0]->method);
        $I->assertNotFalse(filter_var($logins[0]->ipAddress, FILTER_VALIDATE_IP), 'The address of the sign in is not an IP address: ' . $logins[0]->ipAddress);
        $I->assertSame($user->id, $logins[0]->user->id);
    }

    public function aWrongPasswordIsNotRecorded(IntegrationTester $I) : void
    {
        $user = $I->createUser('inloginlogbad');

        $I->amOnPage('/web.user.login/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-loginForm']),
            [
                'username' => $user->username,
                'password' => 'wrong-Password-1',
            ],
        );

        $I->assertSame(0, $I->em()->getRepository(UserLoginEntity::class)->count(['user' => $user->id]));

        // it is counted for the limits, under the address it came from (the connector of the test sends 127.0.0.1)
        $attempts = $I->em()->getRepository(UserLoginAttemptEntity::class)->findBy(['username' => Strings::lower($user->username)]);
        $I->assertCount(1, $attempts);
        $I->assertSame('127.0.0.1', $attempts[0]->ipAddress);
    }

    public function theHistoryShowsOnlyTheOwnSignInsInPages(IntegrationTester $I) : void
    {
        $user = $I->createUser('inhistory');
        $other = $I->createUser('inhistoryother');

        for ($i = 1; $i <= 24; $i++) {
            $this->signIn($I, $user, '198.51.100.' . $i, new DateTimeImmutable('-' . $i . ' days -1 hour'));
        }

        $this->signIn($I, $other, '203.0.113.200', new DateTimeImmutable());
        $I->em()->flush();

        $I->login($user->username, IntegrationTester::PASSWORD);
        $I->amOnPage('/web.user.login-history/');
        // 24 saved + the sign in of the test
        $I->seeNumberOfElements(Locator::find('li', ['data-timeline' => 'login']), 20);
        $I->see('198.51.100.1', Locator::elementAt(Locator::find('li', ['data-timeline' => 'login']), 2));
        $I->dontSee('203.0.113.200');
        $I->dontSeeElement(Locator::find('*', ['data-newer']));

        $I->amOnPage('/web.user.login-history/?page=2');
        $I->seeNumberOfElements(Locator::find('li', ['data-timeline' => 'login']), 5);
        $I->see('198.51.100.24');
        $I->dontSeeElement(Locator::find('*', ['data-older']));
    }

    public function theAdministratorFiltersTheSignInsOfEverybody(IntegrationTester $I) : void
    {
        $user = $I->createUser('inadminhistory');
        // given in UTC, shown in the time zone of the application
        $this->signIn($I, $user, '203.0.113.77', new DateTimeImmutable('2026-01-15 23:30:00 UTC'));
        $I->em()->flush();

        $I->loginAsAdmin();
        $I->amOnPage('/admin.login-history.list/?' . http_build_query(['grid-filter' => ['username' => $user->username]]));
        $I->see('203.0.113.77', Locator::firstElement('table'));
        $I->see('16.01.2026 00:30:00', Locator::firstElement('table'));
        // the items of the select filter are texts, not translation keys
        $I->see('Zůstat přihlášen', Locator::firstElement('select'));
        $I->dontSee('admin-loginHistory-list.');

        $I->amOnPage(
            '/admin.login-history.list/?' . http_build_query(
                [
                    'grid-filter' => [
                        'ipAddress' => '203.0.113.77',
                        'method' => 'password',
                    ]],
            ),
        );
        $I->see($user->username, Locator::firstElement('table'));

        // not an address: nothing, not an error of the database
        $I->amOnPage(
            '/admin.login-history.list/?' . http_build_query(
                [
                    'grid-filter' => [
                        'ipAddress' => '203.0',
                        'username' => $user->username,
                    ]],
            ),
        );
        $I->dontSee('203.0.113.77', Locator::firstElement('table'));
    }

    public function theUserPageOfTheAdministrationShowsOnlyTheSignInsOfThatUser(IntegrationTester $I) : void
    {
        $user = $I->createUser('inuserpage');
        $other = $I->createUser('inuserpageother');
        $this->signIn($I, $user, '203.0.113.11', new DateTimeImmutable('2026-01-15 23:30:00 UTC'));
        $this->signIn($I, $other, '203.0.113.22', new DateTimeImmutable());
        $I->em()->flush();

        $I->loginAsAdmin();
        $I->amOnPage('/admin.user.edit/default/' . $user->uuid->toString());

        $I->see('203.0.113.11', Locator::find('*', ['data-user-logins']));
        $I->see('16.01.2026 00:30:00', Locator::find('*', ['data-user-logins']));
        $I->dontSee('203.0.113.22', Locator::find('*', ['data-user-logins']));
    }

    private function signIn(IntegrationTester $I, UserEntity $user, string $ipAddress, DateTimeImmutable $createdAt) : void
    {
        $login = new UserLoginEntity(new DateTimeImmutable());
        $login->user = $user;
        $login->method = LoginMethod::Password;
        $login->ipAddress = $ipAddress;
        $login->createdAt = $createdAt;
        $I->em()->persist($login);
    }
}
