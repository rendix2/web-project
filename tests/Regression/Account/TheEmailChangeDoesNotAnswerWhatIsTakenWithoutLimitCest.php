<?php declare(strict_types=1);

namespace Tests\Regression\Account;

use App\Model\Entity\UserEntity;
use Codeception\Util\Locator;
use Tests\Support\RegressionTester;

/**
 * Symptom: a signed in user could ask the change of e-mail form without end whether an address has an account.
 * Cause: the answer is an error of the validation, so onSuccess (which counts the requests) never ran.
 * Fix: a submission refused for a taken address counts as a request, and a blocked visitor is not told at all.
 * Found: 2026-12-25
 * Fails without the fix: the sixth submission still says that the e-mail exists.
 */
class TheEmailChangeDoesNotAnswerWhatIsTakenWithoutLimitCest
{
    public function theSixthQuestionIsNotAnswered(RegressionTester $I) : void
    {
        $owner = $I->createUser('takenaddress');
        $asking = $I->createUser('askingaddress');
        $I->amOnPage('/web.user.login/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-loginForm']),
            [
                'username' => $asking->username,
                'password' => RegressionTester::PASSWORD,
            ],
        );

        for ($number = 1; $number <= 5; $number++) {
            $this->askFor($I, $owner);
            $I->see($owner->email, Locator::find('div', ['class' => 'invalid-feedback d-block']));
        }

        $this->askFor($I, $owner);

        $I->dontSee('už existuje');
        $I->see('příliš často');
    }

    private function askFor(RegressionTester $I, UserEntity $owner) : void
    {
        $I->amOnPage('/web.user.change-email/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-changeEmailForm']),
            [
                'currentPassword' => RegressionTester::PASSWORD,
                'email' => $owner->email,
            ],
        );
    }
}
