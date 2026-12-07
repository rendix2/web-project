<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordEntity;
use DateTimeImmutable;
use Tests\Support\IntegrationTester;

/**
 * The navigation of the public part (UI/Web/@layout.latte). The language switcher needs real requests (the translator of a
 * test container keeps the first language): Functional/LanguageSwitchCest.
 */
class WebNavigationCest
{
    private const string NAVIGATION = '#web-navigation';

    public function aVisitorFindsLoginAndRegistration(IntegrationTester $I) : void
    {
        $I->amOnPage('/');

        $I->see('Přihlášení', self::NAVIGATION);
        $I->see('Registrace', self::NAVIGATION);
        $I->dontSee('Odhlásit se', self::NAVIGATION);
        $I->dontSee('Administrace', self::NAVIGATION);

        $I->click('Registrace', self::NAVIGATION);
        $I->seeInCurrentUrl('/web.user.registration/');
    }

    public function aSignedInUserReachesTheAccountPagesAndLogsOut(IntegrationTester $I) : void
    {
        $user = $I->createUser('innav');
        $I->login($user->username, IntegrationTester::PASSWORD);

        $I->dontSee('Administrace', self::NAVIGATION);

        foreach (['Zobrazit profil' => '/web.user.view/', 'Upravit údaje' => '/web.user.edit/', 'Změnit heslo' => '/web.user.change-password/', 'Změnit e-mail' => '/web.user.change-email/'] as $link => $url) {
            $I->click($link, self::NAVIGATION);
            $I->seeResponseCodeIs(200);
            $I->seeInCurrentUrl($url);
        }

        $I->click('Odhlásit se', self::NAVIGATION);
        $I->see('Přihlášení', self::NAVIGATION);
        $I->dontSee('Odhlásit se', self::NAVIGATION);
    }

    // Regression (2026-12-07): the navigation did not mark the page that is shown
    public function thePageThatIsShownIsMarkedInTheNavigation(IntegrationTester $I) : void
    {
        $user = $I->createUser('inactive');
        $I->login($user->username, IntegrationTester::PASSWORD);

        $pages = [
            '/web.user.edit/' => 'Upravit údaje',
            '/web.user.change-password/' => 'Změnit heslo',
            '/web.user.change-email/' => 'Změnit e-mail',
            '/web.user.view/default/' . $user->uuid->toString() => 'Zobrazit profil',
        ];

        foreach ($pages as $page => $item) {
            $I->amOnPage($page);
            $I->see($item, self::NAVIGATION . ' .dropdown-item.active');
            $I->seeElement(self::NAVIGATION . ' .dropdown-toggle.active');
        }

        $I->amOnPage('/web.user.devices/');
        $I->see('Zařízení', self::NAVIGATION . ' .nav-link.active');
        $I->dontSeeElement(self::NAVIGATION . ' .dropdown-toggle.active');
        $I->dontSeeElement(self::NAVIGATION . ' .dropdown-item.active');
    }

    public function thePasswordHistoryIsTimelineWithFoldedOlderChanges(IntegrationTester $I) : void
    {
        $user = $I->createUser('intimeline');

        // saved in a mixed order: the page orders them itself
        foreach (['-400 days', 'now', '-25 hours', '-800 days', '-600 days'] as $when) {
            $password = new UserPasswordEntity();
            $password->user = $user;
            $password->password = $user->password;
            $password->createdAt = new DateTimeImmutable($when);
            $user->addUserPasswordEntity($password);
            $I->em()->persist($password);
        }

        $I->em()->flush();
        $I->login($user->username, IntegrationTester::PASSWORD);
        $I->amOnPage('/web.user.change-password/');

        $I->seeNumberOfElements('[data-password-history] li', 3);
        $I->seeNumberOfElements('[data-password-history-older] li', 2);
        $I->see('právě teď', '[data-password-history] li:first-child');
        $I->see('současné', '[data-password-history] li:first-child');
        $I->see('před dnem', '[data-password-history] li:nth-child(2)');
        $I->see('Starší změny (2)');
    }

    public function theEmailHistoryIsTimelineOfOnlyTheOwnAddresses(IntegrationTester $I) : void
    {
        $other = $I->createUser('inmailother');
        $user = $I->createUser('inmailline');

        foreach (['-400 days' => 'second', '-800 days' => 'first', '-25 hours' => 'third', '-900 days' => 'zeroth'] as $when => $address) {
            $this->emailInHistory($I, $user, $address . '-' . $user->email, new DateTimeImmutable($when));
        }

        $this->emailInHistory($I, $user, $user->email, new DateTimeImmutable());
        $this->emailInHistory($I, $other, 'secret-' . $other->email, new DateTimeImmutable());
        $I->em()->flush();

        $I->login($user->username, IntegrationTester::PASSWORD);
        $I->amOnPage('/web.user.change-email/');

        $I->seeNumberOfElements('[data-email-history] li', 3);
        $I->seeNumberOfElements('[data-email-history-older] li', 2);
        $I->see($user->email, '[data-email-history] li:first-child');
        $I->see('současný', '[data-email-history] li:first-child');
        $I->see('third-' . $user->email, '[data-email-history] li:nth-child(2)');
        $I->see('před dnem', '[data-email-history] li:nth-child(2)');
        $I->dontSee('secret-' . $other->email);
    }

    public function theProfileShowsTheAccountOnlyToItsOwner(IntegrationTester $I) : void
    {
        $owner = $I->createUser('inprofileowner');
        $other = $I->createUser('inprofileother');
        $page = '/web.user.view/default/' . $owner->uuid->toString();

        $I->amOnPage($page);
        $I->see('Členem od', '[data-member-since]');
        $I->dontSeeElement('[data-my-account]');
        $I->dontSee($owner->email);

        $I->login($other->username, IntegrationTester::PASSWORD);
        $I->amOnPage($page);
        $I->dontSeeElement('[data-my-account]');
        $I->dontSee($owner->email);

        $I->amOnPage('/web.user.view/default/' . $other->uuid->toString());
        $I->see($other->email, '[data-my-account]');
        $I->see('právě teď', '[data-last-login]');
        $I->see('0', '[data-devices-count]');
    }

    public function theEmailPageShowsTheCurrentEmail(IntegrationTester $I) : void
    {
        $user = $I->createUser('inshowmail');
        $I->login($user->username, IntegrationTester::PASSWORD);

        $I->amOnPage('/web.user.change-email/');
        $I->see($user->email, '[data-current-email]');
    }

    public function anAdminHasTheLinkToTheAdministration(IntegrationTester $I) : void
    {
        $I->loginAsAdmin();

        $I->click('Administrace', self::NAVIGATION);
        $I->seeResponseCodeIs(200);
        $I->seeInCurrentUrl('/admin.user.list/');
    }

    private function emailInHistory(IntegrationTester $I, UserEntity $user, string $email, DateTimeImmutable $createdAt) : void
    {
        $history = new UserEmailEntity();
        $history->user = $user;
        $history->email = $email;
        $history->createdAt = $createdAt;
        $user->addUserEmailEntity($history);
        $I->em()->persist($history);
    }
}
