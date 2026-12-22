<?php declare(strict_types=1);

namespace Tests\Functional;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Tests\Support\FunctionalTester;

/**
 * Smoke test of every server-rendered page for every role: nobody logged in, a plain user (role Normal) and an admin. Each page
 * either renders (200, no Tracy exception) or is refused with the expected code (401 / 403) - never a 500, never shown to whom it
 * is not meant for. A plain HTTP check on purpose: the Acceptance (Selenium) tests drive the UI, but they do not see the status
 * code. `{user}` / `{role}` are replaced by the id of an existing record. A new page belongs into PAGES.
 */
class WebPagesSmokeCest
{
    private const int OK = 200;

    /** redirected to the login page */
    private const int LOGIN = 302;

    /**
     * url => expected answer per role (200 = rendered, LOGIN = sent to the login, otherwise the code it is refused with)
     */
    private const array PAGES = [
        '/' => [
            'anonymous' => self::OK,
            'User' => self::OK,
            'Admin' => self::OK,
        ],
        '/web.user.login/' => [
            'anonymous' => self::OK,
            'User' => self::OK,
            'Admin' => self::OK,
        ],
        '/web.user.registration/' => [
            'anonymous' => self::OK,
            'User' => self::OK,
            'Admin' => self::OK,
        ],
        '/web.user.resend-activation/' => [
            'anonymous' => self::OK,
            'User' => self::OK,
            'Admin' => self::OK,
        ],
        '/web.user.forget-password.request/' => [
            'anonymous' => self::OK,
            'User' => self::OK,
            'Admin' => self::OK,
        ],
        // the link of the warning about an e-mail change: opening it changes nothing, whatever the key
        '/web.user.cancel-email-change/?userId=1&key=none' => [
            'anonymous' => self::OK,
            'User' => self::OK,
            'Admin' => self::OK,
        ],
        // the public profile of a user
        '/web.user.view/default/{user}' => [
            'anonymous' => self::OK,
            'User' => self::OK,
            'Admin' => self::OK,
        ],

        '/web.user.edit/' => [
            'anonymous' => self::LOGIN,
            'User' => self::OK,
            'Admin' => self::OK,
        ],
        '/web.user.change-password/' => [
            'anonymous' => self::LOGIN,
            'User' => self::OK,
            'Admin' => self::OK,
        ],
        '/web.user.change-email/' => [
            'anonymous' => self::LOGIN,
            'User' => self::OK,
            'Admin' => self::OK,
        ],
        '/web.user.delete-account/' => [
            'anonymous' => self::LOGIN,
            'User' => self::OK,
            'Admin' => self::OK,
        ],
        '/web.user.login-history/' => [
            'anonymous' => self::LOGIN,
            'User' => self::OK,
            'Admin' => self::OK,
        ],
        '/web.user.devices/' => [
            'anonymous' => self::LOGIN,
            'User' => self::OK,
            'Admin' => self::OK,
        ],
        // the signals of the list: signing the other devices out redirects back, a device that is not the user's is a 404
        '/web.user.devices/?do=signOutOthers' => [
            'anonymous' => self::LOGIN,
            'User' => self::OK,
            'Admin' => self::OK,
        ],
        '/web.user.devices/?do=signOut&deviceId=999999999' => [
            'anonymous' => self::LOGIN,
            'User' => 404,
            'Admin' => 404,
        ],

        // #[RequiresPermission] (PresenterAccessService): the login page without a login, 403 without the permission
        '/admin.user.list/' => [
            'anonymous' => self::LOGIN,
            'User' => 403,
            'Admin' => self::OK,
        ],
        '/admin.user.create/' => [
            'anonymous' => self::LOGIN,
            'User' => 403,
            'Admin' => self::OK,
        ],
        '/admin.user.edit/default/{user}' => [
            'anonymous' => self::LOGIN,
            'User' => 403,
            'Admin' => self::OK,
        ],
        '/admin.login-history.list/' => [
            'anonymous' => self::LOGIN,
            'User' => 403,
            'Admin' => self::OK,
        ],
        '/admin.role.list/' => [
            'anonymous' => self::LOGIN,
            'User' => 403,
            'Admin' => self::OK,
        ],
        '/admin.role.create/' => [
            'anonymous' => self::LOGIN,
            'User' => 403,
            'Admin' => self::OK,
        ],
        '/admin.role.edit/default/{role}' => [
            'anonymous' => self::LOGIN,
            'User' => 403,
            'Admin' => self::OK,
        ],

        // links with a key nobody has: a refusal, never a 500 (the id is not a number, the key is not a token)
        // activation and confirmation of an e-mail open a page with a button (a GET changes nothing): the wrong key is said by the button
        '/web.user.activation/?userId=1&key=none' => [
            'anonymous' => self::OK,
            'User' => self::OK,
            'Admin' => self::OK,
        ],
        '/web.user.activation/?userId=abc&key=none' => [
            'anonymous' => self::OK,
            'User' => self::OK,
            'Admin' => self::OK,
        ],
        '/web.user.forget-password.change/?userId=1&forgetKey=none' => [
            'anonymous' => 404,
            'User' => 404,
            'Admin' => 404,
        ],
        '/web.user.forget-password.change/?userId=abc&forgetKey=none' => [
            'anonymous' => 404,
            'User' => 404,
            'Admin' => 404,
        ],
        '/web.user.confirm-email/?userId=1&key=none' => [
            'anonymous' => self::OK,
            'User' => self::OK,
            'Admin' => self::OK,
        ],
        '/web.user.confirm-email/?userId=abc&key=none' => [
            'anonymous' => self::OK,
            'User' => self::OK,
            'Admin' => self::OK,
        ],
        '/web.user.cancel-email-change/?userId=abc&key=none' => [
            'anonymous' => self::OK,
            'User' => self::OK,
            'Admin' => self::OK,
        ],
        // signing out is a button (a GET changes nothing): whoever is not signed in is sent to the login (a double click)
        '/web.user.logout/' => [
            'anonymous' => self::LOGIN,
            'User' => self::OK,
            'Admin' => self::OK,
        ],

        // an address that does not exist, an id that is not one
        '/there-is-no-such-page/' => [
            'anonymous' => 404,
            'User' => 404,
            'Admin' => 404,
        ],
        '/web.user.view/default/not-a-uuid' => [
            'anonymous' => 404,
            'User' => 404,
            'Admin' => 404,
        ],
        '/web.user.view/default/00000000-0000-4000-8000-000000000000' => [
            'anonymous' => 404,
            'User' => 404,
            'Admin' => 404,
        ],
        // no route matches a malformed id, so it is a 404 before any permission check
        '/admin.user.edit/default/not-a-uuid' => [
            'anonymous' => 404,
            'User' => 404,
            'Admin' => 404,
        ],
        '/admin.user.edit/default/00000000-0000-4000-8000-000000000000' => [
            'anonymous' => self::LOGIN,
            'User' => 403,
            'Admin' => 404,
        ],
        '/admin.role.edit/default/999999999' => [
            'anonymous' => self::LOGIN,
            'User' => 403,
            'Admin' => 404,
        ],
        '/admin.role.edit/default/abc' => [
            'anonymous' => 404,
            'User' => 404,
            'Admin' => 404,
        ],

        // paging out of the range is the first / the last page, never an error
        '/web.user.login-history/?page=0' => [
            'anonymous' => self::LOGIN,
            'User' => self::OK,
            'Admin' => self::OK,
        ],
        '/web.user.login-history/?page=99999' => [
            'anonymous' => self::LOGIN,
            'User' => self::OK,
            'Admin' => self::OK,
        ],
        '/web.user.login-history/?page=-3' => [
            'anonymous' => self::LOGIN,
            'User' => self::OK,
            'Admin' => self::OK,
        ],

        // every language of the application renders the main pages
        '/?locale=en' => [
            'anonymous' => self::OK,
            'User' => self::OK,
            'Admin' => self::OK,
        ],
        '/?locale=sk' => [
            'anonymous' => self::OK,
            'User' => self::OK,
            'Admin' => self::OK,
        ],
        '/web.user.login/?locale=en' => [
            'anonymous' => self::OK,
            'User' => self::OK,
            'Admin' => self::OK,
        ],
        '/web.user.login/?locale=sk' => [
            'anonymous' => self::OK,
            'User' => self::OK,
            'Admin' => self::OK,
        ],
        '/web.user.registration/?locale=en' => [
            'anonymous' => self::OK,
            'User' => self::OK,
            'Admin' => self::OK,
        ],
        '/web.user.registration/?locale=sk' => [
            'anonymous' => self::OK,
            'User' => self::OK,
            'Admin' => self::OK,
        ],
        '/web.user.edit/?locale=en' => [
            'anonymous' => self::LOGIN,
            'User' => self::OK,
            'Admin' => self::OK,
        ],
        '/web.user.edit/?locale=sk' => [
            'anonymous' => self::LOGIN,
            'User' => self::OK,
            'Admin' => self::OK,
        ],
        '/admin.user.list/?locale=en' => [
            'anonymous' => self::LOGIN,
            'User' => 403,
            'Admin' => self::OK,
        ],
        '/admin.user.list/?locale=sk' => [
            'anonymous' => self::LOGIN,
            'User' => 403,
            'Admin' => self::OK,
        ],
    ];

    /**
     * @param Example<int, string|int> $example
     */
    #[DataProvider('pagesProvider')]
    public function pageAnswersAsExpectedForTheRole(FunctionalTester $I, Example $example) : void
    {
        $page = $example[0];
        $role = $example[1];
        $answer = $example[2];
        assert(is_string($page) && is_string($role) && is_int($answer));

        $I->loginAs($role);
        $I->amOnPage($this->resolve($I, $page));

        if ($answer === self::OK) {
            $I->seePageIsOk($role . ' ' . $page);
        } elseif ($answer === self::LOGIN) {
            $I->seeInCurrentUrl('/web.user.login/');
            $I->seePageIsOk($role . ' ' . $page);
        } else {
            $I->seeRefused($answer, $role . ' ' . $page);
        }
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: int}> url, role, expected answer
     */
    protected function pagesProvider() : array
    {
        $examples = [];

        foreach (self::PAGES as $url => $answers) {
            foreach ($answers as $role => $answer) {
                $examples[$role . ' ' . $url] = [$url, $role, $answer];
            }
        }

        return $examples;
    }

    private function resolve(FunctionalTester $I, string $url) : string
    {
        $em = $I->grabService(EntityManagerDecorator::class);

        if (str_contains($url, '{user}')) {
            $user = $em->getRepository(UserEntity::class)->findOneBy(['username' => 'TestUsername']);
            $I->assertNotNull($user, 'The TestUsername user is missing in the database.');
            $url = str_replace('{user}', (string) $user->uuid, $url);
        }

        if (str_contains($url, '{role}')) {
            $role = $em->getRepository(RoleEntity::class)->findOneBy([], ['id' => 'ASC']);
            $I->assertNotNull($role, 'No role in the database.');
            $url = str_replace('{role}', (string) $role->id, $url);
        }

        return $url;
    }
}
