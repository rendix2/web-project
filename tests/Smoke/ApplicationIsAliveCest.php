<?php declare(strict_types=1);

namespace Tests\Smoke;

use App\Database\EntityManagerDecorator;
use Codeception\Util\Locator;
use Tests\Support\SmokeTester;

/**
 * The shortest check that the application works at all: the container builds, the database answers, the public pages render, the
 * administrator signs in and sees the administration. It runs in seconds and comes first (`make smoke`); when it is red, nothing
 * else is worth running.
 */
class ApplicationIsAliveCest
{
    public function theDatabaseAnswersAndTheFixtureAdministratorExists(SmokeTester $I) : void
    {
        $I->assertEquals(1, $I->grabService(EntityManagerDecorator::class)->getConnection()->fetchOne('select 1'));
        $I->loginAsAdmin();
    }

    public function thePublicPagesRenderWithTheirOwnTitle(SmokeTester $I) : void
    {
        $this->seeTitles($I, ['/', '/web.user.login/', '/web.user.registration/', '/web.user.forget-password.request/', '/web.user.resend-activation/']);
    }

    public function theAdministratorSeesTheAdministrationWithTitles(SmokeTester $I) : void
    {
        $I->loginAsAdmin();

        $this->seeTitles($I, ['/admin.user.list/', '/admin.role.list/', '/admin.login-history.list/', '/admin.user.create/', '/admin.role.create/']);
    }

    public function aSignedInUserSeesHisPagesWithTitles(SmokeTester $I) : void
    {
        $user = $I->createUser('smoketitle');
        $I->login($user->username, SmokeTester::PASSWORD);

        $this->seeTitles(
            $I,
            [
                '/web.user.edit/',
                '/web.user.change-password/',
                '/web.user.change-email/',
                '/web.user.login-history/',
                '/web.user.devices/',
                '/web.user.delete-account/',
            ]
        );
    }

    public function aUnknownPageIs404(SmokeTester $I) : void
    {
        $I->seePageIsRefused('/this-page-does-not-exist/nothing', 404);
    }

    /**
     * Every page answers 200 and has a title: not empty, not a translation key that was not translated (`web-home.title`) and not the
     * title of another page of the list (a tab of the browser, a bookmark and a history entry must tell the pages apart).
     *
     * @param list<string> $urls
     */
    private function seeTitles(SmokeTester $I, array $urls) : void
    {
        $titles = [];

        foreach ($urls as $url) {
            $I->amOnPage($url);
            $I->seeResponseCodeIs(200);

            $title = $I->grabTextFrom(Locator::firstElement('title'));
            $I->assertIsString($title);
            $title = trim($title);
            $I->assertNotSame('', $title, $url . ' has no title.');
            $I->assertDoesNotMatchRegularExpression('~^[a-z0-9-]+(\.[A-Za-z0-9]+)+$~', $title, $url . ' shows a key of the translation as its title.');
            $I->assertArrayNotHasKey($title, $titles, $url . ' has the same title as ' . ($titles[$title] ?? '') . ': "' . $title . '".');
            $titles[$title] = $url;
        }
    }
}
