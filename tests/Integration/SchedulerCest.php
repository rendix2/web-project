<?php declare(strict_types=1);

namespace Tests\Integration;

use App\ConsoleModule\Jobs\CleanupJob;
use Contributte\Scheduler\IScheduler;
use DateTime;
use Tests\Support\IntegrationTester;

/**
 * The scheduler of contributte/scheduler knows the job of the cleanup and asks its cron expression: every hour at :17, nothing else.
 */
class SchedulerCest
{
    public function theCleanupIsDueEveryHourAtMinuteSeventeenOnly(IntegrationTester $I) : void
    {
        $job = $I->grabService(IScheduler::class)->get('cleanup');
        $I->assertInstanceOf(CleanupJob::class, $job);

        $I->assertTrue($job->isDue(new DateTime('2030-01-01 03:17:00')));
        $I->assertTrue($job->isDue(new DateTime('2030-01-01 15:17:00')));
        $I->assertFalse($job->isDue(new DateTime('2030-01-01 03:18:00')));
        $I->assertFalse($job->isDue(new DateTime('2030-01-01 03:16:00')));
        $I->assertFalse($job->isDue(new DateTime('2030-01-01 03:00:00')));
    }

    public function theSchedulerHoldsTheCleanupJob(IntegrationTester $I) : void
    {
        $scheduler = $I->grabService(IScheduler::class);

        $jobs = $scheduler->getAll();

        $I->assertCount(1, $jobs);
        $I->assertInstanceOf(CleanupJob::class, array_values($jobs)[0]);
    }
}
