<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Core\AutoLoginTokenService;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Entity\UserPasswordEntity;
use App\Model\Entity\UserPasswordRequestEntity;
use App\Model\Enum\PasswordResetLinkState;
use App\Model\Facade\PasswordChangeFacade;
use App\Model\Facade\PasswordResetFacade;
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

        $request = new UserPasswordRequestEntity();
        $request->user = $user;
        $request->forgetKeyHash = hash('sha256', 'key-' . $user->id);
        $I->em()->persist($request);
        $I->em()->flush();

        $I->assertSame(PasswordResetLinkState::Valid, $facade->inspect((string) $user->id, 'key-' . $user->id));
        $I->assertSame(PasswordResetLinkState::Unknown, $facade->inspect((string) $user->id, 'another key'));

        $request->validUntil = new DateTimeImmutable('-1 minute');
        $I->em()->flush();

        $I->assertSame(PasswordResetLinkState::Expired, $facade->inspect((string) $user->id, 'key-' . $user->id));
        $I->assertSame(0, $I->em()->getRepository(UserPasswordRequestEntity::class)->count(['user' => $user->id]), 'An expired link kept its request.');
    }

    public function aResetSetsThePasswordAndForgetsTheRequestsAndTokens(IntegrationTester $I) : void
    {
        $user = $I->createUser('pwreset2');
        $I->grabService(AutoLoginTokenService::class)->issue($user, '127.0.0.1', null, null);
        $facade = $I->grabService(PasswordResetFacade::class);

        $request = new UserPasswordRequestEntity();
        $request->user = $user;
        $request->forgetKeyHash = hash('sha256', 'key-' . $user->id);
        $I->em()->persist($request);
        $I->em()->flush();

        $facade->reset($user, self::NEW_PASSWORD);

        $saved = $I->reload($user::class, $user->id);
        $I->assertNotNull($saved);
        $I->assertTrue($I->grabService(Passwords::class)->verify(self::NEW_PASSWORD, $saved->password));
        $I->assertSame(0, $I->em()->getRepository(UserPasswordRequestEntity::class)->count(['user' => $saved->id]));
        $I->assertSame(0, $I->em()->getRepository(UserAutoLoginEntity::class)->count(['user' => $saved->id]));
        $I->assertTrue($facade->wasUsedBefore($saved, self::NEW_PASSWORD));
    }
}
