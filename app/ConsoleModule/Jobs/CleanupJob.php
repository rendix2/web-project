<?php declare(strict_types=1);

namespace App\ConsoleModule\Jobs;

use App\Model\Facade\CleanupFacade;
use Contributte\Scheduler\ExpressionJob;

/**
 * The cleanup of expired records as a job of contributte/scheduler (`scheduler:run`, config/ext/scheduler.neon): every hour at :17 (the same
 * work as the command `app:cleanup`, which stays for a run by hand). Every hour, not once a day: the scheduler only logs a job that throws and
 * does not try it again (Scheduler::run()), so a failed run (the database was down) is repeated by the next due time within an hour; the
 * cleanup is idempotent. The minute is read in the time zone of PHP (Europe/Paris).
 *
 * Looked up before: Nette (application, di: "from the command line or by cron", no scheduler) and Contributte (contributte/scheduler is it).
 */
final class CleanupJob extends ExpressionJob
{
    public const string Cron = '17 * * * *';

    public function __construct(
        private readonly CleanupFacade $cleanupFacade,
    )
    {
        parent::__construct(self::Cron);
    }

    public function run() : void
    {
        $this->cleanupFacade->cleanUp();
    }
}
