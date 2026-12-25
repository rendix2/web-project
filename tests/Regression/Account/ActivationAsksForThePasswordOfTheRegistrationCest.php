<?php declare(strict_types=1);

namespace Tests\Regression\Account;

use App\Model\Entity\UserActivationEntity;
use App\Model\Entity\UserEntity;
use App\Service\LinkTokenService;
use Codeception\Util\Locator;
use Contributte\Translation\Translator;
use DateTimeImmutable;
use Tests\Support\RegressionTester;

/**
 * Symptom: who registered somebody else's address with a password of their own got the account as soon as the owner of the address
 * clicked the link of the mail.
 * Cause: the link alone activated the account.
 * Fix: the activation asks for the password of the registration.
 * Found: 2026-12-25
 * Fails without the fix: the account is active after the button without any password.
 */
class ActivationAsksForThePasswordOfTheRegistrationCest
{
    public function theLinkAloneActivatesNothing(RegressionTester $I) : void
    {
        $user = $I->createUser('activationpw', false);
        $activation = new UserActivationEntity(new DateTimeImmutable());
        $activation->user = $user;
        $activation->activationKeyHash = $I->grabService(LinkTokenService::class)->hash('secret-of-the-link');
        $activation->validUntil = new DateTimeImmutable('+1 day');
        $I->em()->persist($activation);
        $I->em()->flush();
        $url = '/web.user.activation/?userId=' . $user->id . '&key=secret-of-the-link';
        $form = Locator::find('form', ['id' => 'frm-activateForm']);
        $guesses = ['', 'Wrong-password-1'];

        foreach ($guesses as $guess) {
            $I->amOnPage($url);
            $I->submitForm($form, ['password' => $guess]);
            $key = $guess === '' ? 'required' : 'notMatch';
            $I->see($I->grabService(Translator::class)->translate('web-user-activation.form.password.' . $key));
            $I->assertFalse($this->isActive($I, $user), 'Activated with "' . $guess . '".');
        }

        $I->amOnPage($url);
        $I->submitForm($form, ['password' => RegressionTester::PASSWORD]);
        $I->assertTrue($this->isActive($I, $user));
    }

    private function isActive(RegressionTester $I, UserEntity $user) : bool
    {
        $I->em()->clear();
        $stored = $I->em()->getRepository(UserEntity::class)->find($user->id);
        $I->assertNotNull($stored);

        return $stored->isActive;
    }
}
