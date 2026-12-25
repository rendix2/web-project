<?php declare(strict_types=1);

namespace Tests\Regression\Account;

use App\Model\Entity\UserEntity;
use App\Model\Enum\FormAttemptType;
use App\Service\FormAttemptService;
use Codeception\Util\Locator;
use Contributte\Translation\Translator;
use Tests\Support\RegressionTester;

/**
 * Symptom: a signed in user could ask for a change of the e-mail without end, and every request sends a mail with their own name
 * to any address they type.
 * Cause: the form had no rate limit.
 * Fix: FormAttemptType::EmailChange, counted per account and per IP address.
 * Found: 2026-12-24
 * Fails without the fix: the sixth mail within an hour is sent.
 */
class EmailChangeRequestsAreLimitedCest
{
    public function theAccountAndTheIpOfTheClientHaveLimits(RegressionTester $I) : void
    {
        $first = $this->signedIn($I, 'maillimit');

        for ($number = 1; $number <= 5; $number++) {
            $this->askFor($I, $number . '-' . $first->email);
            $I->assertSame(1, $I->countSentMails($number . '-' . $first->email));
        }

        $this->askFor($I, '6-' . $first->email);
        $I->assertSame(0, $I->countSentMails('6-' . $first->email), 'The sixth request of the account was sent.');

        // another account from the same IP address
        $I->amOnPage('/web.user.logout/');
        $I->submitForm(Locator::find('form', ['id' => 'frm-logoutForm']), []);
        $second = $this->signedIn($I, 'maillimitip');
        $this->askFor($I, 'new-' . $second->email);
        $I->assertSame(0, $I->countSentMails('new-' . $second->email), 'The limit of the IP address does not hold.');
    }

    public function theLimitOfTheAccountHoldsFromAnyAddressOfTheClient(RegressionTester $I) : void
    {
        $user = $this->signedIn($I, 'maillimitaccount');
        $attempts = $I->grabService(FormAttemptService::class);

        for ($number = 1; $number <= 5; $number++) {
            $attempts->log(FormAttemptType::EmailChange, $user->email, '203.0.113.' . $number);
        }

        $this->askFor($I, 'new-' . $user->email);

        $I->assertSame(0, $I->countSentMails('new-' . $user->email));
    }

    public function onceOneLimitIsReachedTheFormDoesNotSayWhetherAnAddressIsTaken(RegressionTester $I) : void
    {
        $other = $I->createUser('maillimittaken');
        $user = $this->signedIn($I, 'maillimitsilent');
        $message = $I->grabService(Translator::class)->translate('admin-user-edit.form.email.exists', ['email' => $other->email]);

        $this->askFor($I, $other->email);
        $I->see($message);

        // the limit of the account only, the IP address of the client is free
        $attempts = $I->grabService(FormAttemptService::class);

        for ($number = 1; $number <= 5; $number++) {
            $attempts->log(FormAttemptType::EmailChange, $user->email, '203.0.113.' . $number);
        }

        $this->askFor($I, $other->email);
        $I->dontSee($message);
    }

    private function signedIn(RegressionTester $I, string $label) : UserEntity
    {
        $user = $I->createUser($label);
        $I->amOnPage('/web.user.login/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-loginForm']),
            [
                'username' => $user->username,
                'password' => RegressionTester::PASSWORD,
            ],
        );

        return $user;
    }

    private function askFor(RegressionTester $I, string $email) : void
    {
        $I->amOnPage('/web.user.change-email/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-changeEmailForm']),
            [
                'currentPassword' => RegressionTester::PASSWORD,
                'email' => $email,
            ],
        );
    }
}
