<?php declare(strict_types=1);

namespace Tests\Regression\Account;

use Codeception\Util\Locator;
use Tests\Support\RegressionTester;

/**
 * Symptom: whether an e-mail or a username has an account could be asked of the registration form without end, from a blocked
 * address too.
 * Cause: the answer is an error of the validation, so onSuccess (which counted the attempts) never ran.
 * Fix: a submission refused for a taken value counts as an attempt, and a blocked address is not told at all.
 * Found: 2026-12-25
 * Fails without the fix: the sixth submission still says that the e-mail exists.
 */
class TheRegistrationDoesNotAnswerWhatIsTakenWithoutLimitCest
{
    public function theSixthQuestionIsNotAnswered(RegressionTester $I) : void
    {
        $user = $I->createUser('enumeration');

        for ($number = 1; $number <= 3; $number++) {
            $this->register($I, 'free' . $number . $user->username, $user->email);
            $I->see($user->email, Locator::find('div', ['class' => 'invalid-feedback d-block']));
        }

        for ($number = 4; $number <= 5; $number++) {
            $this->register($I, $user->username, 'free' . $number . $user->email);
            $I->see($user->username, Locator::find('div', ['class' => 'invalid-feedback d-block']));
        }

        $this->register($I, 'free6' . $user->username, $user->email);

        $I->dontSee('už existuje');
        $I->see('Příliš mnoho registrací');
    }

    private function register(RegressionTester $I, string $username, string $email) : void
    {
        $I->amOnPage('/web.user.registration/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-registrationForm']),
            [
                'name' => 'Some',
                'surname' => 'Body',
                'username' => $username,
                'email' => $email,
                'password' => 'Long-enough-pass-91x',
                'password2' => 'Long-enough-pass-91x',
            ],
        );
    }
}
