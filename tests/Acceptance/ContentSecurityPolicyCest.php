<?php declare(strict_types=1);

namespace Tests\Acceptance;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserEntity;
use Codeception\Util\Locator;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Tests\Support\AcceptanceTester;

/**
 * The Content-Security-Policy blocks nothing a page needs. A blocked style, image or script does not break a test on its own: the
 * browser only writes it to the console, so the console is read. The JavaScript of the pages is used: the menu of the profile, the
 * password toggle, a filter and the inline edit of a grid.
 *
 * From family-tree (maps and an editor there, this project has grids, forms and the menus).
 */
class ContentSecurityPolicyCest
{
    public function thePagesAndTheirScriptsAreNotBlocked(AcceptanceTester $I) : void
    {
        /** @var EntityManagerDecorator $em */
        $em = $I->grabService(EntityManagerDecorator::class);
        $admin = $em->getRepository(UserEntity::class)->findOneBy(['username' => 'TestUsername']);
        $I->assertNotNull($admin, 'The fixture user TestUsername is missing (make db).');

        $I->resizeWindow(1400, 1000);

        $I->amOnPage('/web.user.registration/');
        $I->click(Locator::firstElement(Locator::find('*', ['data-password-toggle'])));
        $blocked = $this->violations($I, 'registration');

        $I->amOnPage('/web.user.login/');
        $I->fillField('username', 'TestUsername');
        $I->fillField('password', 'secret');
        $I->click(Locator::find('button', ['name' => 'login']));
        $I->wait(1);

        $pages = [
            '/admin.user.edit/default/' . $admin->uuid,
            '/admin.role.list/',
            '/admin.login-history.list/',
            '/web.user.login-history/',
            '/admin.user.list/',
        ];

        foreach ($pages as $page) {
            $I->amOnPage($page);
            $I->wait(1);
            $blocked = [...$blocked, ...$this->violations($I, $page)];
        }

        // the dropdown of the menu (the public layout), a filter of the grid and the inline edit of a row: they build their own elements
        $I->amOnPage('/web.user.login-history/');
        $I->click(Locator::find('a', ['data-account-toggle' => '1']));
        $I->wait(1);
        $blocked = [...$blocked, ...$this->violations($I, 'menu')];

        $I->amOnPage('/admin.user.list/');
        $I->executeJS('document.getElementById("tracy-debug")?.remove(); document.documentElement.style.scrollBehavior = "auto";');
        $I->selectOption(Locator::find('select', ['name' => 'filter[isActive]']), '1');
        $I->wait(1);
        $blocked = [...$blocked, ...$this->violations($I, 'filter')];

        $I->amOnPage('/admin.user.list/');
        $I->executeJS('document.getElementById("tracy-debug")?.remove(); document.documentElement.style.scrollBehavior = "auto";');
        $I->click(Locator::find('a', ['href' => '/admin.user.list/?grid-id=' . $admin->uuid . '&do=grid-inlineEdit']));
        $I->waitForElement(Locator::find('*', ['name' => 'inline_edit[submit]']), 10);
        $blocked = [...$blocked, ...$this->violations($I, 'inline edit')];

        $I->assertSame([], $blocked, implode("\n", $blocked));

        // the console really shows a violation: without this the empty list above would prove nothing
        $I->executeJS('new Image().src = "https://blocked.invalid/picture.png";');
        $I->wait(1);
        $I->assertNotSame([], $this->violations($I, 'positive control'));
    }

    /**
     * @return list<string>
     */
    private function violations(AcceptanceTester $I, string $page) : array
    {
        /** @var list<array{level: string, message: string}> $logs */
        $logs = $I->executeInSelenium(static fn (RemoteWebDriver $webDriver) : array => $webDriver->manage()->getLog('browser'));
        $violations = [];

        foreach ($logs as $entry) {
            if (str_contains($entry['message'], 'Content Security Policy')) {
                $violations[] = $page . ': ' . substr($entry['message'], 0, 300);
            }
        }

        return $violations;
    }
}
