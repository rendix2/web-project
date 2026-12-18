<?php declare(strict_types=1);

namespace Tests\E2E;

use App\Core\AutoLoginAuthenticator;
use App\Model\Entity\UserAutoLoginEntity;
use Codeception\Util\Locator;
use Tests\Support\E2ETester;

/**
 * Way 8: the page of the signed in devices lists the "stay logged in" records of the user, signs one of them or all the others out and
 * never touches the records of another user.
 */
class SignedInDevicesCest
{
    public function aDeviceIsSignedOutFromTheList(E2ETester $I) : void
    {
        $user = $I->createUser('e2edevice');
        $other = $I->createUser('e2edeviceother');
        $this->rememberDevice($I, $other->username);
        $otherRows = $I->em()->getRepository(UserAutoLoginEntity::class)->findBy(['user' => $other->id]);
        $I->assertCount(1, $otherRows);

        $this->rememberDevice($I, $user->username);
        $this->rememberDevice($I, $user->username);

        $rows = $I->em()->getRepository(UserAutoLoginEntity::class)->findBy(['user' => $user->id], ['id' => 'ASC']);
        $I->assertCount(2, $rows);
        [$old, $current] = $rows;

        $I->amOnPage('/web.user.devices/');
        $oldRow = Locator::find('tr', ['data-device' => (string) $old->id]);
        $currentRow = Locator::find('tr', ['data-device' => (string) $current->id]);
        $I->seeElement($oldRow);
        $I->seeElement($currentRow);
        $I->see('Toto zařízení', $currentRow);
        $I->dontSee('Toto zařízení', $oldRow);
        $I->dontSee('Odhlásit', $currentRow);

        $I->click('Odhlásit', $oldRow);
        $I->waitForMessage('Zařízení bylo odhlášeno.');

        // only that record is gone; the current device and the other user's device stay
        $I->em()->clear();
        $left = $I->em()->getRepository(UserAutoLoginEntity::class)->findBy(['user' => $user->id]);
        $I->assertCount(1, $left);
        $I->assertSame($current->id, $left[0]->id);
        $I->assertCount(1, $I->em()->getRepository(UserAutoLoginEntity::class)->findBy(['user' => $other->id]));
        $I->dontSeeElement($oldRow);
        $I->seeElement($currentRow);
    }

    public function allTheOtherDevicesAreSignedOut(E2ETester $I) : void
    {
        $user = $I->createUser('e2edevices');
        $other = $I->createUser('e2edevicesother');
        $this->rememberDevice($I, $other->username);

        $this->rememberDevice($I, $user->username);
        $this->rememberDevice($I, $user->username);
        $this->rememberDevice($I, $user->username);
        $rows = $I->em()->getRepository(UserAutoLoginEntity::class)->findBy(['user' => $user->id], ['id' => 'ASC']);
        $I->assertCount(3, $rows);
        $current = $rows[2];

        $I->amOnPage('/web.user.devices/');
        $I->click('Odhlásit ostatní');
        $I->waitForMessage('Ostatní zařízení byla odhlášena.');

        $I->em()->clear();
        $left = $I->em()->getRepository(UserAutoLoginEntity::class)->findBy(['user' => $user->id]);
        $I->assertCount(1, $left);
        $I->assertSame($current->id, $left[0]->id);
        $I->assertCount(1, $I->em()->getRepository(UserAutoLoginEntity::class)->findBy(['user' => $other->id]));

        // the current device is still signed in and its record still works
        $I->amOnPage('/web.user.devices/');
        $I->see('Toto zařízení', Locator::find('tr', ['data-device' => (string) $current->id]));
        $I->assertNotNull($I->grabCookie(AutoLoginAuthenticator::COOKIE_NAME));
    }

    /**
     * A new "device": the browser forgets its cookies and signs in with "stay logged in".
     */
    private function rememberDevice(E2ETester $I, string $username) : void
    {
        $I->resetCookie('PHPSESSID');
        $I->resetCookie(AutoLoginAuthenticator::COOKIE_NAME);
        $I->signInInBrowser($username, E2ETester::PASSWORD, true);
    }
}
