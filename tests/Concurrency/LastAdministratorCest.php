<?php declare(strict_types=1);

namespace Tests\Concurrency;

use App\Model\Entity\UserEntity;
use App\Model\Enum\BuiltInRole;
use Codeception\Attribute\Group;
use Tests\Support\Concurrency\DatabaseConnection;
use Tests\Support\Concurrency\RowLock;
use Tests\Support\Concurrency\WorkerProcess;
use Tests\Support\ConcurrencyTester;

/**
 * Two administrators, and each of them takes the other one away at the same moment (the role Admin taken, the account deleted, the
 * account deactivated): one administrator must stay. `LastAdministratorService::isLast()` is a READ (how many others are there?)
 * followed by a WRITE; in PostgreSQL's READ COMMITTED both requests read "one other" before either one writes, and both go on.
 *
 * The race is made exactly, not by luck: the test holds a lock on the row of the FIRST account, so the worker that changes it stops
 * between its check and its write; the SECOND worker then does its whole action; only then the lock is let go. Whatever the
 * implementation does, the end must be the same: exactly one change goes through, the other is refused, one active administrator is left.
 *
 * The fixture administrator (TestUsername) is deactivated for the time of a test, otherwise he would always be "another" administrator;
 * `_after` activates him again (a run killed in the middle: `make test-database`).
 */
#[Group('serial')]
class LastAdministratorCest
{
    private const float SECONDS = 20.0;

    private DatabaseConnection $database;

    public function _before(ConcurrencyTester $I) : void
    {
        $this->database = new DatabaseConnection($I->em()->getConnection()->getParams());
        $this->setFixtureAdministratorActive($I, false);
    }

    public function _after(ConcurrencyTester $I) : void
    {
        $this->setFixtureAdministratorActive($I, true);
    }

    public function theAdminRoleTakenFromBothAdministratorsAtOnceLeavesOne(ConcurrencyTester $I) : void
    {
        [$first, $second] = $this->twoAdministrators($I);

        $results = $this->race(
            $I,
            $first,
            [
                'action' => 'removeAdminRole',
                'userId' => $first,
                'role' => BuiltInRole::Admin->value,
            ],
            [
                'action' => 'removeAdminRole',
                'userId' => $second,
                'role' => BuiltInRole::Admin->value,
            ],
        );

        $I->assertSame(['Changed', 'LastAdministrator'], $results, 'Exactly one of the two changes may go through.');
        $I->assertSame(1, $this->activeAdministrators($I), 'One active administrator must stay.');
    }

    public function bothAdministratorsDeletedAtOnceLeavesOne(ConcurrencyTester $I) : void
    {
        [$first, $second] = $this->twoAdministrators($I);

        $results = $this->race(
            $I,
            $first,
            [
                'action' => 'deleteAccount',
                'userId' => $first,
            ],
            [
                'action' => 'deleteAccount',
                'userId' => $second,
            ],
        );

        $I->assertSame(['Deleted', 'LastAdministrator'], $results, 'Exactly one of the two accounts may be deleted.');
        $I->assertSame(1, $this->activeAdministrators($I), 'One active administrator must stay.');
    }

    public function bothAdministratorsDeactivatedAtOnceLeavesOne(ConcurrencyTester $I) : void
    {
        [$first, $second] = $this->twoAdministrators($I);

        $results = $this->race(
            $I,
            $first,
            [
                'action' => 'deactivate',
                'userId' => $first,
            ],
            [
                'action' => 'deactivate',
                'userId' => $second,
            ],
        );

        $I->assertSame(['LastAdministrator', 'Saved'], $results, 'Exactly one of the two accounts may be deactivated.');
        $I->assertSame(1, $this->activeAdministrators($I), 'One active administrator must stay.');
    }

    /**
     * @param array<string, mixed> $firstJob the action on the account whose row the test locks (it stops before its write)
     * @param array<string, mixed> $secondJob the same action on the other account
     * @return list<string> the sorted results of the two workers
     */
    private function race(ConcurrencyTester $I, int $lockedUserId, array $firstJob, array $secondJob) : array
    {
        $monitor = $this->database->open();
        $lock = new RowLock($this->database->open(), $this->usersTable($I), $lockedUserId);

        try {
            $first = new WorkerProcess('wp-conc-1', $firstJob, $monitor);
            $I->assertTrue($first->waitUntilBlocked(self::SECONDS), 'The first worker did not reach its write (it should wait for the row).');

            // the whole action of the second one while the first waits; when the code serialises the two (a lock of its own), the second
            // waits too and this ends as soon as it does
            $second = new WorkerProcess('wp-conc-2', $secondJob, $monitor);
            $I->assertTrue($second->waitUntilExitedOrBlocked(self::SECONDS), 'The second worker neither ended nor waited.');
        } finally {
            $lock->release();
        }

        $I->assertTrue($first->waitForExit(self::SECONDS), 'The first worker did not end after the lock was let go.');
        $I->assertTrue($second->waitForExit(self::SECONDS), 'The second worker did not end.');

        $results = [];

        $workers = [$first, $second];

        foreach ($workers as $worker) {
            $answer = $worker->answer();
            $I->assertArrayNotHasKey('exception', $answer, 'A worker threw ' . ($answer['exception'] ?? '') . ': ' . ($answer['message'] ?? ''));
            $results[] = $answer['result'];
        }

        sort($results);

        return $results;
    }

    /**
     * @return array{int, int} the ids of two active administrators made for the test
     */
    private function twoAdministrators(ConcurrencyTester $I) : array
    {
        $first = $I->createUser('concurrencyone', true, BuiltInRole::Admin->value);
        $second = $I->createUser('concurrencytwo', true, BuiltInRole::Admin->value);
        $I->assertSame(2, $this->activeAdministrators($I), 'Only the two accounts of the test may be active administrators.');

        return [$first->id, $second->id];
    }

    private function activeAdministrators(ConcurrencyTester $I) : int
    {
        $I->em()->clear();

        $count = $I->em()
            ->getRepository(UserEntity::class)
            ->createQueryBuilder('_user')
            ->select('COUNT(_user.id)')
            ->join('_user.roles', '_role')
            ->where('_role.name = :admin')
            ->andWhere('_user.isActive = :active')
            ->setParameter('admin', BuiltInRole::Admin->value)
            ->setParameter('active', true)
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $count;
    }

    private function setFixtureAdministratorActive(ConcurrencyTester $I, bool $active) : void
    {
        $I->em()
            ->createQueryBuilder()
            ->update(UserEntity::class, '_user')
            ->set('_user.isActive', ':active')
            ->where('_user.username = :username')
            ->setParameter('active', $active)
            ->setParameter('username', 'TestUsername')
            ->getQuery()
            ->execute();
        $I->em()->clear();
    }

    private function usersTable(ConcurrencyTester $I) : string
    {
        return $I->em()->getClassMetadata(UserEntity::class)->getTableName();
    }
}
