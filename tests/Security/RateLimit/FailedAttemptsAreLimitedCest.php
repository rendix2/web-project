<?php declare(strict_types=1);

namespace Tests\Security\RateLimit;

use App\Model\Entity\FormAttemptEntity;
use App\Model\Entity\UserLoginAttemptEntity;
use App\Model\Enum\CurrentPasswordResult;
use App\Model\Enum\FormAttemptType;
use App\Service\CurrentPasswordCheckService;
use Codeception\Attribute\Group;
use Codeception\Util\Locator;
use Tests\Support\SecurityTester;

/**
 * Guessing is slowed down end to end, through the forms as a visitor uses them: after 5 wrong passwords even the RIGHT one is refused for
 * 15 minutes, the refusal does not depend on the address the guess came from, a new activation e-mail is asked for at most 3 times per
 * quarter of an hour, and the current password of a signed in user is guessed at most 5 times. The services are pinned one by one in
 * Functional/LoginThrottlingCest and Integration/RegistrationSpamCest; this is the whole path.
 */
// serial: the limit of failed logins is per IP and every shard comes from the same one (`make test-parallel`)
#[Group('serial')]
class FailedAttemptsAreLimitedCest
{
    private const string IP = '127.0.0.1';

    public function _before(SecurityTester $I) : void
    {
        $this->forgetAttempts($I);
    }

    public function _after(SecurityTester $I) : void
    {
        $this->forgetAttempts($I);
    }

    public function theRightPasswordIsRefusedAfterFiveWrongOnes(SecurityTester $I) : void
    {
        $user = $I->createUser('ratelogin');

        for ($i = 0; $i < 5; $i++) {
            $this->tryToLogin($I, $user->username, 'Wrong-Passw0rd-' . $i);
        }

        $this->tryToLogin($I, $user->username, SecurityTester::PASSWORD);

        $I->amOnPage('/web.user.edit/');
        $I->seeInCurrentUrl('/web.user.login/');
    }

    public function fourWrongPasswordsDoNotBlockTheRightOne(SecurityTester $I) : void
    {
        $user = $I->createUser('rateunder');

        for ($i = 0; $i < 4; $i++) {
            $this->tryToLogin($I, $user->username, 'Wrong-Passw0rd-' . $i);
        }

        $this->tryToLogin($I, $user->username, SecurityTester::PASSWORD);

        $I->amOnPage('/web.user.edit/');
        $I->dontSeeInCurrentUrl('/web.user.login/');
    }

    public function theLimitEndsAfterFifteenMinutes(SecurityTester $I) : void
    {
        $user = $I->createUser('ratewindow');

        for ($i = 0; $i < 5; $i++) {
            $this->tryToLogin($I, $user->username, 'Wrong-Passw0rd-' . $i);
        }

        $em = $I->em();

        foreach ($em->getRepository(UserLoginAttemptEntity::class)->findBy(['username' => $user->username]) as $attempt) {
            $attempt->createdAt = $attempt->createdAt->modify('-16 minutes');
        }

        $em->flush();

        $this->tryToLogin($I, $user->username, SecurityTester::PASSWORD);

        $I->amOnPage('/web.user.edit/');
        $I->dontSeeInCurrentUrl('/web.user.login/');
    }

    public function aNewActivationEmailIsAskedForAtMostThreeTimes(SecurityTester $I) : void
    {
        $email = 'rateresend' . random_int(100000, 999999) . '@example.com';

        for ($i = 0; $i < 5; $i++) {
            $I->amOnPage('/web.user.resend-activation/');
            $I->submitForm('form', ['email' => $email]);
            $I->seeResponseCodeIs(200);
        }

        $I->em()->clear();
        $I->assertSame(
            3,
            $I->em()
                ->getRepository(FormAttemptEntity::class)
                ->count(
                    [
                        'type' => FormAttemptType::ActivationResend,
                        'email' => $email,
                    ],
                ),
        );

        $this->forgetFormAttempts($I, $email);
    }

    public function theCurrentPasswordIsGuessedAtMostFiveTimes(SecurityTester $I) : void
    {
        $user = $I->createUser('ratecurrent');
        $service = $I->grabService(CurrentPasswordCheckService::class);

        for ($i = 0; $i < 5; $i++) {
            $I->assertSame(CurrentPasswordResult::Wrong, $service->check($user, 'Wrong-Passw0rd-' . $i));
        }

        $I->assertSame(
            CurrentPasswordResult::Blocked,
            $service->check($user, SecurityTester::PASSWORD),
            'The right password guessed after five wrong ones is still checked.'
        );

        $this->forgetFormAttempts($I, $user->email);
    }

    private function tryToLogin(SecurityTester $I, string $username, string $password) : void
    {
        $I->amOnPage('/web.user.login/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-loginForm']),
            [
                'username' => $username,
                'password' => $password,
            ],
        );
        $I->seeResponseCodeIs(200);
    }

    private function forgetAttempts(SecurityTester $I) : void
    {
        $I->em()->getConnection()->executeStatement('DELETE FROM user_login_attempt WHERE ip_address = ?::inet', [self::IP]);
    }

    private function forgetFormAttempts(SecurityTester $I, string $email) : void
    {
        $I->em()->getConnection()->executeStatement('DELETE FROM form_attempt WHERE email = ?', [$email]);
    }
}
