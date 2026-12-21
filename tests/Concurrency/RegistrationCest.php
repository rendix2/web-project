<?php declare(strict_types=1);

namespace Tests\Concurrency;

use App\Model\Entity\UserEntity;
use Codeception\Attribute\Group;
use Tests\Support\Concurrency\DatabaseConnection;
use Tests\Support\Concurrency\WorkerProcess;
use Tests\Support\ConcurrencyTester;

/**
 * Two people register the same username at the same moment (the form checks the free username BEFORE, both pass): the unique index
 * of the database decides, not the application. One account is made, the other request ends with a refusal of the database that the
 * presenter turns into the error message of the form, and nothing half-made stays (no account without its history rows).
 */
#[Group('serial')]
class RegistrationCest
{
    private const float SECONDS = 30.0;

    public function theSameUsernameRegisteredAtOnceMakesOneAccount(ConcurrencyTester $I) : void
    {
        $database = new DatabaseConnection($I->em()->getConnection()->getParams());
        $monitor = $database->open();
        $tag = 'concreg' . random_int(100000, 999999);
        // both workers boot first and then start the action at the same moment
        $startAt = microtime(true) + 3.0;

        $first = new WorkerProcess(
            'wp-conc-1',
            [
                'action' => 'register',
                'username' => $tag,
                'email' => $tag . '.one@example.com',
                'startAt' => $startAt,
            ],
            $monitor,
        );
        $second = new WorkerProcess(
            'wp-conc-2',
            [
                'action' => 'register',
                'username' => strtoupper($tag),
                'email' => $tag . '.two@example.com',
                'startAt' => $startAt,
            ],
            $monitor,
        );

        $I->assertTrue($first->waitForExit(self::SECONDS), 'The first worker did not end.');
        $I->assertTrue($second->waitForExit(self::SECONDS), 'The second worker did not end.');

        $answers = [$first->answer(), $second->answer()];
        $registered = array_values(array_filter($answers, fn (array $answer) : bool => ($answer['result'] ?? '') === 'Registered'));
        $refused = array_values(array_filter($answers, fn (array $answer) : bool => isset($answer['exception'])));

        $I->em()->clear();
        $users = $I->em()
            ->getRepository(UserEntity::class)
            ->createQueryBuilder('_user')
            ->where('LOWER(_user.username) = :username')
            ->setParameter('username', strtolower($tag))
            ->getQuery()
            ->getResult();

        foreach ($users as $user) {
            $I->assertInstanceOf(UserEntity::class, $user);
            // the rows of the web server's side are not the test's own: tell the cleanup about them
            $I->trackCreatedEntity(UserEntity::class, $user->id);
        }

        $I->assertCount(1, $registered, 'Exactly one registration may succeed: ' . json_encode($answers));
        $I->assertCount(1, $refused, 'The other one must be refused: ' . json_encode($answers));
        $I->assertStringContainsString('UniqueConstraintViolationException', $refused[0]['exception'] ?? '');
        $I->assertCount(1, $users, 'Exactly one account must exist.');
    }
}
