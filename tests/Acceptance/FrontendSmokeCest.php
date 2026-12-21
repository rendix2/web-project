<?php declare(strict_types=1);

namespace Tests\Acceptance;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use Codeception\Util\Locator;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Tests\Support\AcceptanceTester;

/**
 * Loads the pages in a real browser and fails on any JavaScript error (a broken library after an upgrade, e.g. a
 * Bootstrap 4 plugin under Bootstrap 5, shows up here and nowhere else) or a Tracy screen.
 */
class FrontendSmokeCest
{
    public function pagesLoadWithoutJavaScriptErrors(AcceptanceTester $I) : void
    {
        /** @var EntityManagerDecorator $em */
        $em = $I->grabService(EntityManagerDecorator::class);

        $user = $em->getRepository(UserEntity::class)->findOneBy(['username' => 'TestUsername']);
        $role = $em->getRepository(RoleEntity::class)->findOneBy([]);

        $I->assertNotNull($user, 'The fixture user TestUsername is missing (make db).');
        $I->assertNotNull($role);

        $I->resizeWindow(1400, 1000);

        $check = static function (string $page) use ($I) : array {
            $I->amOnPage($page);
            $I->wait(1);

            $problems = [];
            /** @var list<mixed> $logs */
            $logs = $I->executeInSelenium(
                static fn (RemoteWebDriver $webDriver) : array => $webDriver->manage()->getLog('browser'),
            );

            foreach ($logs as $entry) {
                $message = is_array($entry) ? ($entry['message'] ?? null) : null;

                if (is_array($entry) && ($entry['level'] ?? null) === 'SEVERE' && is_string($message) && !str_contains($message, 'favicon')) {
                    $problems[] = $page . ': ' . substr($message, 0, 300);
                }
            }

            if ($I->executeJS('return document.getElementById("tracy-bs") !== null;') === true) {
                $problems[] = $page . ': Tracy exception screen';
            }

            return $problems;
        };

        $problems = [];

        $pages = [
            '/',
            '/web.user.login/',
            '/web.user.registration/',
            '/web.user.forget-password.request/',
            '/web.user.resend-activation/',
            '/?locale=en',
            '/?locale=sk',
            '/web.user.login/?locale=en',
            '/web.user.registration/?locale=sk',
        ];

        foreach ($pages as $page) {
            $problems = array_merge($problems, $check($page));
        }

        $I->amOnPage('/web.user.login/');
        $I->fillField('username', 'TestUsername');
        $I->fillField('password', 'secret');
        $I->click(Locator::find('button', ['name' => 'login']));
        $I->wait(1);

        $adminPages = [
            '/admin.user.list/',
            '/admin.user.create/',
            '/admin.user.edit/default/' . $user->uuid,
            '/admin.role.list/',
            '/admin.role.create/',
            '/admin.role.edit/default/' . $role->id,
            '/web.user.view/default/' . $user->uuid,
            '/web.user.edit/',
            '/web.user.change-password/',
            '/web.user.change-email/',
            '/web.user.delete-account/',
            '/web.user.login-history/',
            '/web.user.devices/',
            '/admin.login-history.list/',
            '/admin.user.list/?locale=en',
            '/admin.user.list/?locale=sk',
            '/admin.role.list/?locale=en',
            '/web.user.edit/?locale=sk',
            '/web.user.login-history/?locale=en',
        ];

        foreach ($adminPages as $page) {
            $problems = array_merge($problems, $check($page));
        }

        $I->assertSame([], $problems, "JavaScript errors:\n" . implode("\n", $problems));
    }
}
