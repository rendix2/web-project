<?php declare(strict_types=1);

namespace Tests\Functional;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Entity\UserEntity;
use Codeception\Util\Locator;
use DateTimeImmutable;
use Nette\Security\Passwords;
use Tests\Support\Data\DefaultLanguage;
use Tests\Support\FunctionalTester;

/**
 * The device you are on signs out by the logout, not by the list of devices (DevicesPresenter::handleSignOut, DeviceRule): its own id
 * is a 404 and its "stay logged in" record stays.
 */
class OwnDeviceIsNotSignedOutByTheListCest
{
    private const string PASSWORD = 'Abcdefgh1234!x';

    public function theOwnDeviceIsRefusedAndItsRecordStays(FunctionalTester $I) : void
    {
        $user = $this->createUser($I);

        $I->amOnPage('/web.user.login/');
        $I->checkOption(Locator::find('*', ['id' => 'frm-loginForm-stayLoggedIn']));
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-loginForm']),
            [
                'username' => $user->username,
                'password' => self::PASSWORD,
            ],
        );

        $em = $this->em($I);
        $em->clear();
        $devices = $em->getRepository(UserAutoLoginEntity::class)->findBy(['user' => $user->id]);
        $I->assertCount(1, $devices);

        $I->amOnPage('/web.user.devices/?do=signOut&deviceId=' . $devices[0]->id);
        $I->seeRefused(404);

        $em->clear();
        $I->assertCount(1, $em->getRepository(UserAutoLoginEntity::class)->findBy(['user' => $user->id]), 'The own device was signed out.');
    }

    private function createUser(FunctionalTester $I) : UserEntity
    {
        $tag = 'owndev' . random_int(100000, 999999);

        $user = new UserEntity(new DateTimeImmutable());
        $user->language = new DefaultLanguage()->of($this->em($I));
        $user->name = 'Own';
        $user->surname = 'Device';
        $user->username = $tag;
        $user->email = $tag . '@example.com';
        $user->password = $I->grabService(Passwords::class)->hash(self::PASSWORD);
        $user->isActive = true;

        $this->em($I)->persist($user);
        $this->em($I)->flush();
        $I->trackCreatedEntity(UserEntity::class, $user->id);

        return $user;
    }

    private function em(FunctionalTester $I) : EntityManagerDecorator
    {
        return $I->grabService(EntityManagerDecorator::class);
    }
}
