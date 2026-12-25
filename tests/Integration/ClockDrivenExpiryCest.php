<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Core\AutoLoginTokenService;
use App\Database\AttemptLock;
use App\Database\EntityManagerDecorator;
use App\Model\Entity\FormAttemptEntity;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Entity\UserPasswordRequestEntity;
use App\Model\Enum\FormAttemptType;
use App\Model\Enum\LinkState;
use App\Model\Facade\PasswordResetFacade;
use App\Model\Rule\AttemptLimitRule;
use App\Model\Rule\AutoLoginTokenRule;
use App\Model\Rule\ExpiryRule;
use App\Model\Rule\LinkStateRule;
use App\Model\Rule\RecordIdRule;
use App\Service\FormAttemptService;
use App\Service\LinkTokenService;
use App\Service\PasswordChangedMailService;
use App\Service\PendingRequestsService;
use App\Service\UserLoginAttemptCheckService;
use App\Service\UserPasswordService;
use DateTimeImmutable;
use Tests\Support\Clock\FixedClock;
use Tests\Support\IntegrationTester;
use Tracy\ILogger;

/**
 * Expiry decided by the injected PSR-20 clock (Tests\Support\Clock\FixedClock): the exact second a limit window, a token and a reset link
 * stop counting, found by moving the clock instead of waiting or editing the rows.
 */
class ClockDrivenExpiryCest
{
    private const string EMAIL = 'clock.window@example.com';

    public function _after(IntegrationTester $I) : void
    {
        // no user owns this address: CleanupTestData would not find the rows
        $I->em()
            ->createQueryBuilder()
            ->delete(FormAttemptEntity::class, '_attempt')
            ->where('_attempt.email = :email')
            ->setParameter('email', self::EMAIL)
            ->getQuery()
            ->execute();
    }

    public function aLimitWindowEndsAtTheSecondTheTypeSays(IntegrationTester $I) : void
    {
        $type = FormAttemptType::CurrentPassword;
        $real = new FormAttemptService(
            $I->grabService(EntityManagerDecorator::class),
            new FixedClock(new DateTimeImmutable()),
            new AttemptLimitRule(),
            $I->grabService(AttemptLock::class),
        );

        for ($i = 0; $i < $type->maxAttempts(); $i++) {
            $real->log($type, self::EMAIL, '127.0.0.9');
        }

        $loggedAt = new DateTimeImmutable();
        $window = $type->windowSeconds();

        // the attempts were made "now": a clock inside the window sees the block, one second past it does not
        $inside = new FormAttemptService(
            $I->grabService(EntityManagerDecorator::class),
            new FixedClock($loggedAt->modify('+' . ($window - 5) . ' seconds')),
            new AttemptLimitRule(),
            $I->grabService(AttemptLock::class),
        );
        $past = new FormAttemptService(
            $I->grabService(EntityManagerDecorator::class),
            new FixedClock($loggedAt->modify('+' . ($window + 5) . ' seconds')),
            new AttemptLimitRule(),
            $I->grabService(AttemptLock::class),
        );

        $I->assertTrue($inside->isEmailBlocked($type, self::EMAIL));
        $I->assertFalse($past->isEmailBlocked($type, self::EMAIL));
    }

    public function aTokenIsValidToTheSecondAndRotationUsesTheClock(IntegrationTester $I) : void
    {
        $user = $I->createUser('clocktoken');
        $clock = new FixedClock(new DateTimeImmutable('2030-01-01 12:00:00'));
        $tokens = new AutoLoginTokenService(
            $I->grabService(EntityManagerDecorator::class),
            $clock,
            new ExpiryRule(),
            new LinkStateRule(),
            new AutoLoginTokenRule(),
            $I->grabService(ILogger::class),
        );
        $token = $tokens->issue($user, '127.0.0.1', null, null);
        // the entity sets its own validity from the real time: the test fixes it at the instant of the clock
        $record = $I->em()->getRepository(UserAutoLoginEntity::class)->findOneBy(['user' => $user->id]);
        $I->assertNotNull($record);
        $record->validUntil = new DateTimeImmutable('2030-01-01 12:00:00');
        $I->em()->flush();

        // exactly at the expiry it is still valid, a second later it is deleted
        $I->assertNotNull($tokens->find($token));
        $clock->moveTo(new DateTimeImmutable('2030-01-01 12:00:01'));
        $I->assertNull($tokens->find($token));
        $I->assertSame(0, $I->em()->getRepository(UserAutoLoginEntity::class)->count(['user' => $user->id]));

        // a rotation stamps the time of the clock and extends the validity from it
        $again = $tokens->issue($user, '127.0.0.1', null, null);
        $row = $I->em()->getRepository(UserAutoLoginEntity::class)->findOneBy(['user' => $user->id]);
        $I->assertNotNull($row);
        $clock->moveTo(new DateTimeImmutable('2030-01-20 08:30:00'));

        $tokens->rotate($row, $again);

        $I->assertEquals(new DateTimeImmutable('2030-02-19 08:30:00'), $row->validUntil);
        $I->assertNotNull($row->updatedAt);
        $I->assertEquals(new DateTimeImmutable('2030-01-20 08:30:00'), $row->updatedAt);
        $I->assertNotSame(hash('sha256', explode(':', $again)[1]), $row->tokenHash);
    }

    public function aResetLinkIsValidToTheSecond(IntegrationTester $I) : void
    {
        $user = $I->createUser('clockreset');
        $request = new UserPasswordRequestEntity(new DateTimeImmutable());
        $request->user = $user;
        $request->forgetKeyHash = hash('sha256', 'key-' . $user->id);
        $request->validUntil = new DateTimeImmutable('2030-01-01 12:00:00');
        $I->em()->persist($request);
        $I->em()->flush();
        $clock = new FixedClock(new DateTimeImmutable('2030-01-01 12:00:00'));
        $facade = new PasswordResetFacade(
            $I->grabService(EntityManagerDecorator::class),
            $I->grabService(UserPasswordService::class),
            $I->grabService(AutoLoginTokenService::class),
            $I->grabService(PendingRequestsService::class),
            $I->grabService(PasswordChangedMailService::class),
            $I->grabService(LinkTokenService::class),
            $I->grabService(RecordIdRule::class),
            $clock,
            new ExpiryRule(),
            new LinkStateRule(),
            $I->grabService(UserLoginAttemptCheckService::class),
        );

        $I->assertSame(LinkState::Valid, $I->linkStateOf(static fn () => $facade->check((string) $user->id, 'key-' . $user->id)));

        $clock->moveTo(new DateTimeImmutable('2030-01-01 12:00:01'));

        $I->assertSame(LinkState::Expired, $I->linkStateOf(static fn () => $facade->check((string) $user->id, 'key-' . $user->id)));
    }
}
