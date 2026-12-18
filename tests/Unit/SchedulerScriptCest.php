<?php declare(strict_types=1);

namespace Tests\Unit;

use Tests\Support\UnitTester;

/**
 * bin/scheduler.sh runs the cleanup again and again; the development compose file starts it.
 */
class SchedulerScriptCest
{
    public function itRunsTheCommandAgainAfterEveryRun(UnitTester $I) : void
    {
        $output = $this->run($I, 'echo ran', 3);

        $I->assertSame(3, substr_count($output, "ran\n"));
        $I->assertSame(3, substr_count($output, 'cleanup done, next in 0s'));
    }

    public function failedRunDoesNotStopIt(UnitTester $I) : void
    {
        $output = $this->run($I, 'false', 2);

        $I->assertSame(2, substr_count($output, 'cleanup failed, next try in 0s'));
    }

    public function theDefaultCommandIsTheCleanupOnceDayAndComposeStartsIt(UnitTester $I) : void
    {
        $script = (string) file_get_contents(dirname(__DIR__, 2) . '/bin/scheduler.sh');
        $compose = (string) file_get_contents(dirname(__DIR__, 2) . '/docker-compose.yml');

        $I->assertStringContainsString('console app:cleanup --no-interaction}', $script);
        $I->assertStringContainsString('${CLEANUP_INTERVAL:-86400}', $script);
        $I->assertStringNotContainsString("\r", $script, 'The shell does not read CRLF.');
        $I->assertStringContainsString('/var/www/html/bin/scheduler.sh', $compose);
    }

    private function run(UnitTester $I, string $command, int $runs) : string
    {
        $process = proc_open(
            ['sh', dirname(__DIR__, 2) . '/bin/scheduler.sh'],
            [1 => ['pipe', 'w']],
            $pipes,
            null,
            [
                'CLEANUP_COMMAND' => $command,
                'CLEANUP_RUNS' => (string) $runs,
                'CLEANUP_INTERVAL' => '0',
                'CLEANUP_RETRY' => '0',
                'PATH' => '/usr/local/bin:/usr/bin:/bin',
            ],
        );
        $I->assertIsResource($process);

        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $I->assertSame(0, proc_close($process));

        return $output;
    }
}
