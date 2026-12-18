<?php declare(strict_types=1);

namespace Tests\Security\Authorization;

use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Tests\Support\SecurityTester;

/**
 * No page of the administration answers a visitor or a signed in user without the permission (Core/PresenterAccessService): a visitor
 * is sent to the login, a user with the role Normal gets 403, the administrator the page. Every page of the area is listed, a new one
 * goes here too (the table of the page x role of the Functional suite checks the same over HTTP).
 */
class AdminAreaIsClosedCest
{
    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('adminPages')]
    public function aVisitorIsSentToTheLogin(SecurityTester $I, Example $example) : void
    {
        $url = $example[0];
        assert(is_string($url));

        $I->seeLoginIsRequired($url);
    }

    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('adminPages')]
    public function aUserWithoutThePermissionGets403(SecurityTester $I, Example $example) : void
    {
        $url = $example[0];
        assert(is_string($url));
        $user = $I->createUser('secuser');
        $I->login($user->username, SecurityTester::PASSWORD);

        $I->seePageIsRefused($url, 403);
    }

    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('adminPages')]
    public function theAdministratorSeesThePage(SecurityTester $I, Example $example) : void
    {
        $url = $example[0];
        assert(is_string($url));
        $I->loginAsAdmin();

        $I->amOnPage($url);
        $I->seeResponseCodeIs(200);
    }

    /**
     * @return list<array{string}>
     */
    protected function adminPages() : array
    {
        return [
            ['/admin.user.list/'],
            ['/admin.user.create/'],
            ['/admin.login-history.list/'],
            ['/admin.role.list/'],
            ['/admin.role.create/'],
        ];
    }
}
