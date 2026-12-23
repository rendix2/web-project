<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Core\AutoLoginAuthenticator;
use App\Core\AutoLoginTokenService;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Facade\SignedInDevicesFacade;
use Codeception\Util\Locator;
use Tests\Support\IntegrationTester;

class SignedInDevicesCest
{
    public function thePageListsTheDevicesOfTheUser(IntegrationTester $I) : void
    {
        $user = $I->createUser('indev');
        $tokens = $I->grabService(AutoLoginTokenService::class);
        $tokens->issue($user, '10.0.0.1', 'CZ', 'OtherBrowser');
        $I->setCookie(AutoLoginAuthenticator::COOKIE_NAME, $tokens->issue($user, '10.0.0.2', null, 'ThisBrowser'));

        $I->amOnPage('/web.user.devices/');

        $I->see('OtherBrowser');
        $I->see('10.0.0.1 (CZ)');

        // the badge is on the row of this device and on no other
        foreach ($I->em()->getRepository(UserAutoLoginEntity::class)->findBy(['user' => $user->id]) as $device) {
            $row = Locator::find('tr', ['data-device' => (string) $device->id]);

            if ($device->userAgent === 'ThisBrowser') {
                $I->see('Toto zařízení', $row);
            } else {
                $I->dontSee('Toto zařízení', $row);
            }
        }

        $I->click('Odhlásit ostatní');

        $I->see('Ostatní zařízení byla odhlášena.');
        $I->dontSee('OtherBrowser');
        $I->assertSame(1, $I->em()->getRepository(UserAutoLoginEntity::class)->count(['user' => $user->id]));
    }

    /**
     * The record gone means signed out, not only "not remembered": the running session of that device ends too.
     */
    public function theSessionOfSignedOutDeviceEnds(IntegrationTester $I) : void
    {
        $user = $I->createUser('indevout');
        $I->setCookie(AutoLoginAuthenticator::COOKIE_NAME, $I->grabService(AutoLoginTokenService::class)->issue($user, '10.0.0.3', null, 'Browser'));
        $I->amOnPage('/web.user.edit/');
        $I->seeResponseCodeIs(200);
        $I->seeInCurrentUrl('/web.user.edit/');

        $facade = $I->grabService(SignedInDevicesFacade::class);
        $devices = $facade->devicesOf($user);
        $I->assertCount(1, $devices);
        $I->assertTrue($facade->signOut($user, $devices[0]->id));

        $I->seeLoginIsRequired('/web.user.edit/');
    }

    public function theDeviceOfSomebodyElseIsNeverSignedOut(IntegrationTester $I) : void
    {
        $owner = $I->createUser('indevowner');
        $stranger = $I->createUser('indevstranger');
        $I->grabService(AutoLoginTokenService::class)->issue($owner, '10.0.0.4', null, 'Browser');
        $facade = $I->grabService(SignedInDevicesFacade::class);
        $device = $facade->devicesOf($owner)[0];

        $I->assertFalse($facade->signOut($stranger, $device->id));
        $I->assertCount(1, $facade->devicesOf($owner));
    }
}
