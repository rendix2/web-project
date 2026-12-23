<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordEntity;
use Codeception\Util\Locator;
use DateTimeImmutable;
use Tests\Support\IntegrationTester;

/**
 * The navigation of the public part (UI/Web/@layout.latte). The language switcher needs real requests (the translator of a
 * test container keeps the first language): Functional/LanguageSwitchCest.
 */
class WebNavigationCest
{
    public function aVisitorFindsLoginAndRegistration(IntegrationTester $I) : void
    {
        $I->amOnPage('/');

        $I->see('Přihlášení', $this->navigation());
        $I->see('Registrace', $this->navigation());
        $I->dontSee('Odhlásit se', $this->navigation());
        $I->dontSee('Administrace', $this->navigation());

        $I->click('Registrace', $this->navigation());
        $I->seeInCurrentUrl('/web.user.registration/');
    }

    public function aSignedInUserReachesTheAccountPagesAndLogsOut(IntegrationTester $I) : void
    {
        $user = $I->createUser('innav');
        $I->login($user->username, IntegrationTester::PASSWORD);

        $I->dontSee('Administrace', $this->navigation());

        $urls = [
            'Zobrazit profil' => '/web.user.view/',
            'Upravit údaje' => '/web.user.edit/',
            'Změnit heslo' => '/web.user.change-password/',
            'Změnit e-mail' => '/web.user.change-email/',
        ];

        foreach ($urls as $link => $url) {
            $I->click($link, $this->navigation());
            $I->seeResponseCodeIs(200);
            $I->seeInCurrentUrl($url);
        }

        $I->click('Odhlásit se', $this->navigation());
        $I->see('Přihlášení', $this->navigation());
        $I->dontSee('Odhlásit se', $this->navigation());
    }

    public function thePasswordHistoryIsTimelineWithFoldedOlderChanges(IntegrationTester $I) : void
    {
        $user = $I->createUser('intimeline');

        // saved in a mixed order: the page orders them itself
        $whens = ['-400 days', 'now', '-25 hours', '-800 days', '-600 days'];

        foreach ($whens as $when) {
            $password = new UserPasswordEntity(new DateTimeImmutable());
            $password->user = $user;
            $password->password = $user->password;
            $password->createdAt = new DateTimeImmutable($when);
            $user->addUserPasswordEntity($password);
            $I->em()->persist($password);
        }

        $I->em()->flush();
        $I->login($user->username, IntegrationTester::PASSWORD);
        $I->amOnPage('/web.user.change-password/');

        $I->seeNumberOfElements(Locator::find('li', ['data-timeline' => 'password']), 3);
        $I->seeNumberOfElements(Locator::find('li', ['data-timeline' => 'password-older']), 2);
        $I->see('právě teď', Locator::elementAt(Locator::find('li', ['data-timeline' => 'password']), 1));
        $I->see('současné', Locator::elementAt(Locator::find('li', ['data-timeline' => 'password']), 1));
        $I->see('před dnem', Locator::elementAt(Locator::find('li', ['data-timeline' => 'password']), 2));
        $I->see('Starší změny (2)');
    }

    public function theEmailHistoryIsTimelineOfOnlyTheOwnAddresses(IntegrationTester $I) : void
    {
        $other = $I->createUser('inmailother');
        $user = $I->createUser('inmailline');

        $addressByWhen = [
            '-400 days' => 'second',
            '-800 days' => 'first',
            '-25 hours' => 'third',
            '-900 days' => 'zeroth',
        ];

        foreach ($addressByWhen as $when => $address) {
            $this->emailInHistory($I, $user, $address . '-' . $user->email, new DateTimeImmutable($when));
        }

        $this->emailInHistory($I, $user, $user->email, new DateTimeImmutable());
        $this->emailInHistory($I, $other, 'secret-' . $other->email, new DateTimeImmutable());
        $I->em()->flush();

        $I->login($user->username, IntegrationTester::PASSWORD);
        $I->amOnPage('/web.user.change-email/');

        $I->seeNumberOfElements(Locator::find('li', ['data-timeline' => 'email']), 3);
        $I->seeNumberOfElements(Locator::find('li', ['data-timeline' => 'email-older']), 2);
        $I->see($user->email, Locator::elementAt(Locator::find('li', ['data-timeline' => 'email']), 1));
        $I->see('současný', Locator::elementAt(Locator::find('li', ['data-timeline' => 'email']), 1));
        $I->see('third-' . $user->email, Locator::elementAt(Locator::find('li', ['data-timeline' => 'email']), 2));
        $I->see('před dnem', Locator::elementAt(Locator::find('li', ['data-timeline' => 'email']), 2));
        $I->dontSee('secret-' . $other->email);
    }

    public function theProfileShowsTheAccountOnlyToItsOwner(IntegrationTester $I) : void
    {
        $owner = $I->createUser('inprofileowner');
        $other = $I->createUser('inprofileother');
        $page = '/web.user.view/default/' . $owner->uuid->toString();

        $I->amOnPage($page);
        $I->see('Členem od', Locator::find('*', ['data-member-since']));
        $I->dontSeeElement(Locator::find('*', ['data-my-account']));
        $I->dontSee($owner->email);

        $I->login($other->username, IntegrationTester::PASSWORD);
        $I->amOnPage($page);
        $I->dontSeeElement(Locator::find('*', ['data-my-account']));
        $I->dontSee($owner->email);

        $I->amOnPage('/web.user.view/default/' . $other->uuid->toString());
        $I->see($other->email, Locator::find('*', ['data-my-account']));
        $I->see('právě teď', Locator::find('*', ['data-last-login']));
        $I->see('0', Locator::find('*', ['data-devices-count']));
    }

    public function theEmailPageShowsTheCurrentEmail(IntegrationTester $I) : void
    {
        $user = $I->createUser('inshowmail');
        $I->login($user->username, IntegrationTester::PASSWORD);

        $I->amOnPage('/web.user.change-email/');
        $I->see($user->email, Locator::find('*', ['data-current-email']));
    }

    public function anAdminHasTheLinkToTheAdministration(IntegrationTester $I) : void
    {
        $I->loginAsAdmin();

        $I->click('Administrace', $this->navigation());
        $I->seeResponseCodeIs(200);
        $I->seeInCurrentUrl('/admin.user.list/');
    }

    private function emailInHistory(IntegrationTester $I, UserEntity $user, string $email, DateTimeImmutable $createdAt) : void
    {
        $history = new UserEmailEntity(new DateTimeImmutable());
        $history->user = $user;
        $history->email = $email;
        $history->createdAt = $createdAt;
        $user->addUserEmailEntity($history);
        $I->em()->persist($history);
    }

    private function navigation() : string
    {
        return Locator::find('*', ['id' => 'web-navigation']);
    }
}
