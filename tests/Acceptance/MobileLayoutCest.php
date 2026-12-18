<?php declare(strict_types=1);

namespace Tests\Acceptance;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use Codeception\Util\Locator;
use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use PHPUnit\Framework\Assert;
use Tests\Support\AcceptanceTester;

/**
 * A phone: no page is wider than the window (the datagrid of the users was 758 px in a 390 px window, it scrolls inside itself
 * now) and both menus are folded behind a button.
 */
class MobileLayoutCest
{
    private const int WIDTH = 390;

    public function noPageIsWiderThanThePhone(AcceptanceTester $I) : void
    {
        /** @var EntityManagerDecorator $em */
        $em = $I->grabService(EntityManagerDecorator::class);

        $user = $em->getRepository(UserEntity::class)->findOneBy(['username' => 'TestUsername']);
        $role = $em->getRepository(RoleEntity::class)->findOneBy([], ['id' => 'ASC']);

        Assert::assertNotNull($user);
        Assert::assertNotNull($role);

        $this->emulatePhone($I);
        $this->login($I);

        $pages = [
            '/',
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
            '/web.user.devices/',
            '/web.user.login-history/',
            '/admin.login-history.list/',
            '/web.user.cancel-email-change/?userId=' . $user->id . '&key=none',
        ];

        $problems = [];

        foreach ($pages as $page) {
            $I->amOnPage($page);
            $I->wait(1);

            /** @var array{window: int, page: int} $width */
            $width = $I->executeJS('return {window: window.innerWidth, page: document.documentElement.scrollWidth};');

            Assert::assertLessThanOrEqual(self::WIDTH, $width['window'], 'The browser window is not as narrow as a phone.');

            if ($width['page'] > $width['window']) {
                $problems[] = $page . ': ' . $width['page'] . ' px in a window of ' . $width['window'] . ' px';
            }
        }

        Assert::assertSame([], $problems, implode("\n", $problems));
    }

    public function theMenusAreFoldedBehindButton(AcceptanceTester $I) : void
    {
        $this->emulatePhone($I);
        $this->login($I);

        $menus = [
            'web' => '/',
            'admin' => '/admin.user.list/',
        ];

        foreach ($menus as $menu => $page) {
            $link = Locator::find('a', ['data-menu' => $menu . '-first']);

            $I->amOnPage($page);
            $I->wait(1);
            $I->dontSeeElement($link);
            $I->click(Locator::find('button', ['data-bs-target' => '#' . $menu . '-menu']));
            $I->waitForElementVisible($link, 5);
        }
    }

    // a window of Chrome cannot be narrower than 500 px: the phone is emulated
    private function emulatePhone(AcceptanceTester $I) : void
    {
        $I->executeInSelenium(
            static function (RemoteWebDriver $webDriver) : void {
                (new ChromeDevToolsDriver($webDriver))
                    ->execute(
                        'Emulation.setDeviceMetricsOverride',
                        [
                            'width' => self::WIDTH,
                            'height' => 844,
                            'deviceScaleFactor' => 1,
                            'mobile' => true,
                        ],
                    );
            },
        );
    }

    private function login(AcceptanceTester $I) : void
    {
        $I->amOnPage('/web.user.login/');
        $I->fillField('username', 'TestUsername');
        $I->fillField('password', 'secret');
        $I->click(Locator::find('button', ['name' => 'login']));
        $I->wait(1);
    }
}
