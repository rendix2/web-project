<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Model\Entity\UserLoginAttemptEntity;
use App\Model\Enum\FormAttemptType;
use App\Service\FormAttemptService;
use App\Service\UserLoginAttemptCheckService;
use App\Service\UserPasswordRequestAttemptCheckService;
use Closure;
use Tests\Support\MutationTester;

/**
 * Under which keys the limits are locked, and that a counted sign in attempt is written and taken back.
 *
 * Target: app/Service/FormAttemptService.php
 * Target: app/Service/UserPasswordRequestAttemptCheckService.php
 * Target: app/Service/UserLoginAttemptCheckService.php
 * Missed because: the locks are seen only by two requests at once (the suite Concurrency, not run by Infection)
 * Found: 2026-12-25 by `make infection`
 */
class AttemptLocksCest
{
    public function aFormIsLockedByWhatItLimits(MutationTester $I) : void
    {
        $service = $I->grabService(FormAttemptService::class);
        $types = FormAttemptType::cases();

        foreach ($types as $type) {
            $expected = [];

            if ($type->limitsIp()) {
                $expected[] = $type->value . ':ip:127.0.0.8';
            }

            if ($type->limitsEmail()) {
                $expected[] = $type->value . ':email:lock@example.com';
            }

            $this->assertLocks($I, $expected, static fn () : bool => $service->claim($type, ' Lock@Example.com ', '127.0.0.8'));
        }
    }

    public function aPasswordResetIsLockedByTheAddressAndTheEmail(MutationTester $I) : void
    {
        $service = $I->grabService(UserPasswordRequestAttemptCheckService::class);

        $this->assertLocks(
            $I,
            ['reset:ip:127.0.0.8', 'reset:email:lock@example.com'],
            static fn () : bool => $service->claim('Lock@Example.com', '127.0.0.8'),
        );
    }

    public function aSignInIsLockedByTheAddressAndTheUserName(MutationTester $I) : void
    {
        $service = $I->grabService(UserLoginAttemptCheckService::class);

        $this->assertLocks(
            $I,
            ['login:ip:127.0.0.8', 'login:name:lock-name'],
            static fn () : bool => $service->claim('Lock-Name', '127.0.0.8') instanceof UserLoginAttemptEntity,
        );
    }

    public function attemptsKeepTheirCountryAndGoWhenReleased(MutationTester $I) : void
    {
        $service = $I->grabService(UserLoginAttemptCheckService::class);
        $attempt = $service->claim('lock-attempt-' . random_int(100000, 999999), '127.0.0.8');
        $I->assertInstanceOf(UserLoginAttemptEntity::class, $attempt);
        $id = $attempt->id;
        $attempt->countryCode = 'XX';
        $I->em()->flush();

        // a private address has no country
        $service->describe($attempt);
        $I->em()->refresh($attempt);
        $I->assertSame('Local', $attempt->countryCode);

        $service->release($attempt);
        $I->assertSame(0, $I->em()->getRepository(UserLoginAttemptEntity::class)->count(['id' => $id]));
    }

    /**
     * The advisory locks live until the end of the transaction: inside one that is rolled back they can be read, and nothing stays.
     *
     * @param list<string> $keys
     * @param Closure(): bool $claim
     */
    private function assertLocks(MutationTester $I, array $keys, Closure $claim) : void
    {
        $connection = $I->em()->getConnection();
        $connection->beginTransaction();

        try {
            $claim();
            $held = $connection->fetchFirstColumn(
                "SELECT (classid::bigint << 32) | objid::bigint FROM pg_locks WHERE locktype = 'advisory' AND pid = pg_backend_pid()"
            );
            $expected = [];

            foreach ($keys as $key) {
                $hash = $connection->fetchOne('SELECT hashtext(?)::bigint', [$key]);
                assert(is_int($hash));
                $expected[] = $hash;
            }

            sort($held);
            sort($expected);
            $I->assertSame($expected, $held, implode(', ', $keys));
        } finally {
            $connection->rollBack();
            $I->em()->clear();
        }
    }
}
