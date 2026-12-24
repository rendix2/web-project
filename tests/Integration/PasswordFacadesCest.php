<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Core\AutoLoginTokenService;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Entity\UserLoginAttemptEntity;
use App\Model\Entity\UserPasswordEntity;
use App\Model\Entity\UserPasswordRequestEntity;
use App\Model\Enum\LinkState;
use App\Model\Facade\PasswordChangeFacade;
use App\Model\Facade\PasswordResetFacade;
use App\Service\PasswordResetLinkException;
use App\Service\UserPasswordService;
use DateTimeImmutable;
use Nette\Security\Passwords;
use Tests\Support\IntegrationTester;

/**
 * The use-cases of the password, each its own facade (a change of the signed in user, a reset by the link of the e-mail).
 */
class PasswordFacadesCest
{
    private const string NEW_PASSWORD = 'Abcdefgh1234!N';

    public function aChangeSetsTheHashKeepsTheHistoryAndEndsTheTokens(IntegrationTester $I) : void
    {
        $user = $I->createUser('pwchange');
        $I->grabService(AutoLoginTokenService::class)->issue($user, '127.0.0.1', null, null);
        $facade = $I->grabService(PasswordChangeFacade::class);

        $I->assertTrue($I->grabService(UserPasswordService::class)->isCurrent($user, IntegrationTester::PASSWORD));
        $I->assertFalse($I->grabService(UserPasswordService::class)->isCurrent($user, 'something else'));

        $facade->change($user, self::NEW_PASSWORD);

        $saved = $I->reload($user::class, $user->id);
        $I->assertNotNull($saved);
        $I->assertTrue($I->grabService(Passwords::class)->verify(self::NEW_PASSWORD, $saved->password));
        $I->assertSame(1, $I->em()->getRepository(UserPasswordEntity::class)->count(['user' => $saved->id]));
        $I->assertSame(0, $I->em()->getRepository(UserAutoLoginEntity::class)->count(['user' => $saved->id]));
        $I->assertTrue($facade->wasUsedBefore($saved, self::NEW_PASSWORD));
        $I->assertFalse($facade->wasUsedBefore($saved, 'never used'));
    }

    public function aResetLinkIsValidUnknownOrExpired(IntegrationTester $I) : void
    {
        $user = $I->createUser('pwreset');
        $facade = $I->grabService(PasswordResetFacade::class);

        $request = new UserPasswordRequestEntity(new DateTimeImmutable());
        $request->user = $user;
        $request->forgetKeyHash = hash('sha256', 'key-' . $user->id);
        $I->em()->persist($request);
        $I->em()->flush();

        $I->assertSame(LinkState::Valid, $I->linkStateOf(static fn () => $facade->check((string) $user->id, 'key-' . $user->id)));
        $I->assertSame(LinkState::Unknown, $I->linkStateOf(static fn () => $facade->check((string) $user->id, 'another key')));

        $request->validUntil = new DateTimeImmutable('-1 minute');
        $I->em()->flush();

        $I->assertSame(LinkState::Expired, $I->linkStateOf(static fn () => $facade->check((string) $user->id, 'key-' . $user->id)));
        $I->assertSame(0, $I->em()->getRepository(UserPasswordRequestEntity::class)->count(['user' => $user->id]), 'An expired link kept its request.');
    }

    /**
     * Regression: after the forgotten password was reset the user was still blocked by the failed attempts (5 / 15 min) that made
     * him ask for the reset, and could not sign in with the new password. Only the attempts of that username go, never those of
     * the others (or of the IP).
     */
    public function aResetClearsTheFailedLoginsOfThatUsernameOnly(IntegrationTester $I) : void
    {
        $user = $I->createUser('pwresetattempts');
        $other = $I->createUser('pwresetother');

        $usernames = [strtoupper($user->username), $user->username, $other->username];

        foreach ($usernames as $username) {
            $attempt = new UserLoginAttemptEntity(new DateTimeImmutable());
            $attempt->username = $username;
            $attempt->ipAddress = '203.0.113.9';
            $I->em()->persist($attempt);
        }

        $I->em()->flush();

        $I->createPasswordRequest($user, 'reset-secret');
        $I->grabService(PasswordResetFacade::class)->reset((string) $user->id, 'reset-secret', self::NEW_PASSWORD);

        $I->em()->clear();
        $repository = $I->em()->getRepository(UserLoginAttemptEntity::class);
        $I->assertSame(0, $repository->count(['username' => $user->username]) + $repository->count(['username' => strtoupper($user->username)]));
        $I->assertSame(1, $repository->count(['username' => $other->username]), 'The attempts of another username must stay.');

        foreach ($repository->findBy(['username' => $other->username]) as $attempt) {
            $I->em()->remove($attempt);
        }

        $I->em()->flush();
    }

    public function aResetSetsThePasswordAndForgetsTheRequestsAndTokens(IntegrationTester $I) : void
    {
        $user = $I->createUser('pwreset2');
        $I->grabService(AutoLoginTokenService::class)->issue($user, '127.0.0.1', null, null);
        $facade = $I->grabService(PasswordResetFacade::class);

        $request = new UserPasswordRequestEntity(new DateTimeImmutable());
        $request->user = $user;
        $request->forgetKeyHash = hash('sha256', 'key-' . $user->id);
        $I->em()->persist($request);
        $I->em()->flush();

        $I->assertSame(LinkState::Valid, $I->linkStateOf(static fn () => $facade->reset((string) $user->id, 'key-' . $user->id, self::NEW_PASSWORD)));

        $saved = $I->reload($user::class, $user->id);
        $I->assertNotNull($saved);
        $I->assertTrue($I->grabService(Passwords::class)->verify(self::NEW_PASSWORD, $saved->password));
        $I->assertSame(0, $I->em()->getRepository(UserPasswordRequestEntity::class)->count(['user' => $saved->id]));
        $I->assertSame(0, $I->em()->getRepository(UserAutoLoginEntity::class)->count(['user' => $saved->id]));
        $I->assertTrue($I->grabService(UserPasswordService::class)->wasUsedBefore($saved, self::NEW_PASSWORD));
    }

    /**
     * The secret and the expiry are checked by the facade that changes the password, not only by the page: a request that has
     * a wrong secret, an expired one or the secret of ANOTHER user changes nothing.
     */
    public function aResetWithoutValidLinkChangesNothing(IntegrationTester $I) : void
    {
        $user = $I->createUser('pwresetguard');
        $other = $I->createUser('pwresetguardother');
        $I->createPasswordRequest($other, 'other-secret');
        $expired = $I->createPasswordRequest($user, 'expired-secret');
        $expired->validUntil = new DateTimeImmutable('-1 minute');
        $I->em()->flush();
        $facade = $I->grabService(PasswordResetFacade::class);
        $hash = $user->password;

        $I->assertSame(LinkState::Unknown, $I->linkStateOf(static fn () => $facade->reset((string) $user->id, 'wrong-secret', self::NEW_PASSWORD)));
        $I->assertSame(LinkState::Unknown, $I->linkStateOf(static fn () => $facade->reset((string) $user->id, '', self::NEW_PASSWORD)));
        $I->assertSame(LinkState::Unknown, $I->linkStateOf(static fn () => $facade->reset((string) $user->id, 'other-secret', self::NEW_PASSWORD)));
        $I->assertSame(LinkState::Unknown, $I->linkStateOf(static fn () => $facade->reset('not-a-number', 'other-secret', self::NEW_PASSWORD)));
        $refusal = null;

        try {
            $facade->wasUsedBefore((string) $user->id, 'wrong-secret', IntegrationTester::PASSWORD);
        } catch (PasswordResetLinkException $exception) {
            $refusal = $exception->getMessage();
        }

        $I->assertSame('The link of the forgotten password is not valid: Unknown', $refusal);
        $I->assertSame(LinkState::Expired, $I->linkStateOf(static fn () => $facade->reset((string) $user->id, 'expired-secret', self::NEW_PASSWORD)));

        $saved = $I->reload($user::class, $user->id);
        $I->assertNotNull($saved);
        $I->assertSame($hash, $saved->password, 'A reset without a valid link changed the password.');
        $I->assertSame(1, $I->em()->getRepository(UserPasswordRequestEntity::class)->count(['user' => $other->id]), 'The link of another user was used.');
    }
}
