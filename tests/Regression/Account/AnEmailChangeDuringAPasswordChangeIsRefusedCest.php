<?php declare(strict_types=1);

namespace Tests\Regression\Account;

use App\Model\Entity\UserEmailChangeRequestEntity;
use App\Model\Entity\UserEntity;
use App\Service\FormAttemptService;
use Codeception\Stub;
use Codeception\Util\Locator;
use Nette\DI\Container;
use Tests\Support\RegressionTester;

/**
 * Symptom: a request of an e-mail change that was running while the password changed survived the change: its link still moved
 * the account to the new address.
 * Cause: the request was saved without asking whether the password it was checked with still holds.
 * Fix: the request is saved under the lock of the row of the user and only when the password has not changed.
 * Found: 2026-12-25
 * Fails without the fix: one request waits and its mail is sent.
 */
class AnEmailChangeDuringAPasswordChangeIsRefusedCest
{
    public function nothingWaitsAndNothingIsSent(RegressionTester $I) : void
    {
        $user = $I->createUser('mailduringreset');
        $I->amOnPage('/web.user.login/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-loginForm']),
            [
                'username' => $user->username,
                'password' => RegressionTester::PASSWORD,
            ],
        );
        // another request changes the password between the check of the current one and the saving of the request
        $change = function () use ($I, $user) : void {
            $I->em()
                ->createQueryBuilder()
                ->update(UserEntity::class, '_user')
                ->set('_user.password', ':password')
                ->setParameter('password', 'another-hash')
                ->where('_user.id = :id')
                ->setParameter('id', $user->id)
                ->getQuery()
                ->execute();
        };
        $container = $I->grabService(Container::class);
        $names = $container->findByType(FormAttemptService::class);
        $container->removeService($names[0]);
        $container->addService(
            $names[0],
            Stub::make(
                FormAttemptService::class,
                [
                    'isIpBlocked' => false,
                    'isEmailBlocked' => false,
                    'claim' => function () use ($change) : bool {
                        $change();

                        return true;
                    },
                    'clear' => null,
                ],
            ),
        );

        $I->amOnPage('/web.user.change-email/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-changeEmailForm']),
            [
                'currentPassword' => RegressionTester::PASSWORD,
                'email' => 'new-' . $user->email,
            ],
        );

        $I->em()->clear();
        $I->assertSame(0, $I->em()->getRepository(UserEmailChangeRequestEntity::class)->count(['user' => $user->id]));
        $I->assertSame(0, $I->countSentMails('new-' . $user->email));
    }
}
