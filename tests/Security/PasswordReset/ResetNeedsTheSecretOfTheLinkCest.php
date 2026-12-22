<?php declare(strict_types=1);

namespace Tests\Security\PasswordReset;

use App\Model\Entity\UserEntity;
use Nette\Application\BadRequestException;
use Tests\Support\SecurityTester;

/**
 * The new password is set only by a request that carries the secret of a waiting reset link. The secret was checked only in
 * `actionDefault()`; a signal sent to ANOTHER action of the presenter skips it, and the handler took the account from `userId` alone.
 *
 * Probe: the signal of the form sent to an action that does not exist, for a user who never asked for a reset, without any secret.
 */
class ResetNeedsTheSecretOfTheLinkCest
{
    public function aSignalToAnotherActionDoesNotResetThePassword(SecurityTester $I) : void
    {
        $user = $I->createUser('secresetskip');
        $hashBefore = $user->password;

        $refused = null;

        try {
            $I->sendAjaxPostRequest(
                '/web.user.forget-password.change/skip?userId=' . $user->id . '&do=changePasswordForm-submit',
                [
                    'password' => 'Attacker-Password-1234',
                    'password2' => 'Attacker-Password-1234',
                    'send' => 'Uložit',
                ],
            );
        } catch (BadRequestException $exception) {
            // the answer of the application is a refusal (404): the test container does not catch it
            $refused = $exception;
        }

        $I->assertNotNull($refused, 'The request was not refused.');

        $after = $I->reload(UserEntity::class, $user->id);
        $I->assertNotNull($after);
        $I->assertSame($hashBefore, $after->password, 'The password of an account was reset without the secret of a reset link.');
    }
}
