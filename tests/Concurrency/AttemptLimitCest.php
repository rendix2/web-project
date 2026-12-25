<?php declare(strict_types=1);

namespace Tests\Concurrency;

use App\Model\Entity\FormAttemptEntity;
use App\Model\Entity\UserLoginAttemptEntity;
use App\Model\Entity\UserPasswordRequestAttemptEntity;
use App\Model\Enum\FormAttemptType;
use App\Service\FormAttemptService;
use App\Service\UserLoginAttemptCheckService;
use App\Service\UserPasswordRequestAttemptCheckService;
use Codeception\Attribute\Group;
use Doctrine\DBAL\Connection;
use Tests\Support\Concurrency\DatabaseConnection;
use Tests\Support\Concurrency\TableLock;
use Tests\Support\Concurrency\WorkerProcess;
use Tests\Support\ConcurrencyTester;

/**
 * The limits of attempts are "count, then write": two requests at the same moment must not both take the last attempt. Four
 * attempts exist, two workers try: one more may be written, not two.
 */
#[Group('serial')]
class AttemptLimitCest
{
    private const float SECONDS = 20.0;

    private const string IP = '203.0.113.77';

    public function theLastSignInAttemptIsTakenOnce(ConcurrencyTester $I) : void
    {
        $username = 'conclimit' . random_int(100000, 999999);
        $attempts = $I->grabService(UserLoginAttemptCheckService::class);

        for ($number = 1; $number <= 4; $number++) {
            $attempts->logAttempt($username, self::IP);
        }

        $job = [
            'action' => 'login',
            'username' => $username,
        ];

        try {
            $this->race($I, UserLoginAttemptEntity::class, $job);
            $I->assertSame(5, $I->em()->getRepository(UserLoginAttemptEntity::class)->count(['username' => $username]));
        } finally {
            $attempts->clearAttempts($username);
        }
    }

    public function theLastResetRequestIsTakenOnce(ConcurrencyTester $I) : void
    {
        $email = 'conclimit' . random_int(100000, 999999) . '@example.com';
        $attempts = $I->grabService(UserPasswordRequestAttemptCheckService::class);

        for ($number = 1; $number <= 4; $number++) {
            $attempts->logAttempt($email, self::IP);
        }

        $job = [
            'action' => 'reset',
            'email' => $email,
        ];

        try {
            $this->race($I, UserPasswordRequestAttemptEntity::class, $job);
            $I->assertSame(5, $I->em()->getRepository(UserPasswordRequestAttemptEntity::class)->count(['email' => $email]));
        } finally {
            $I->em()
                ->createQueryBuilder()
                ->delete(UserPasswordRequestAttemptEntity::class, '_row')
                ->where('_row.email = :email')
                ->setParameter('email', $email)
                ->getQuery()
                ->execute();
        }
    }

    public function theLastGuessOfTheCurrentPasswordIsTakenOnce(ConcurrencyTester $I) : void
    {
        $user = $I->createUser('conccurrent');
        $attempts = $I->grabService(FormAttemptService::class);

        for ($number = 1; $number <= 4; $number++) {
            $attempts->log(FormAttemptType::CurrentPassword, $user->email, self::IP);
        }

        $job = [
            'action' => 'currentPassword',
            'userId' => $user->id,
        ];

        try {
            $this->race($I, FormAttemptEntity::class, $job);
            $I->assertSame(5, $I->em()->getRepository(FormAttemptEntity::class)->count(['email' => $user->email]));
        } finally {
            $I->em()
                ->createQueryBuilder()
                ->delete(FormAttemptEntity::class, '_row')
                ->where('_row.email = :email')
                ->setParameter('email', $user->email)
                ->getQuery()
                ->execute();
        }
    }

    /**
     * @param class-string $entity
     * @param array<string, mixed> $job
     */
    private function race(ConcurrencyTester $I, string $entity, array $job) : void
    {
        $parameters = $I->grabService(Connection::class)->getParams();
        $database = new DatabaseConnection($parameters);
        $monitor = $database->open();
        $lock = new TableLock($database->open(), $I->em()->getClassMetadata($entity)->getTableName());

        try {
            $first = new WorkerProcess('wp-limit-1', $job, $monitor);
            $I->assertTrue($first->waitUntilBlocked(self::SECONDS), 'The first worker did not reach its write.');
            $second = new WorkerProcess('wp-limit-2', $job, $monitor);
            $I->assertTrue($second->waitUntilExitedOrBlocked(self::SECONDS), 'The second worker neither ended nor waited.');
        } finally {
            $lock->release();
        }

        $I->assertTrue($first->waitForExit(self::SECONDS), 'The first worker did not end.');
        $I->assertTrue($second->waitForExit(self::SECONDS), 'The second worker did not end.');
        $I->em()->clear();
    }
}
