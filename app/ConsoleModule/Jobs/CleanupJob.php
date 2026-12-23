<?php declare(strict_types=1);

namespace App\ConsoleModule\Jobs;

use App\Model\Facade\CleanupFacade;
use Contributte\Scheduler\ExpressionJob;

/**
 * The daily cleanup of expired records as a job of contributte/scheduler (`scheduler:run`, config/ext/scheduler.neon): 03:00 every day
 * (the same work as the command `app:cleanup`, which stays for a run by hand).
 *
 * Looked up before: Nette (application, di: "from the command line or by cron", no scheduler) and Contributte (contributte/scheduler is it).
 */
final class CleanupJob extends ExpressionJob
{
    public const string Cron = '0 3 * * *';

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
