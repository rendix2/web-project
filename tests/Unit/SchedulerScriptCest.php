<?php declare(strict_types=1);

namespace Tests\Unit;

use Tests\Support\UnitTester;

/**
 * bin/scheduler.sh calls `scheduler:run` every minute; the development compose file starts it.
 */
class SchedulerScriptCest
{
    public function itRunsTheCommandAgainAfterEveryRun(UnitTester $I) : void
    {
        $output = $this->run($I, 'echo ran', 3);

        $I->assertSame(3, substr_count($output, "ran\n"));
        $I->assertSame(3, substr_count($output, 'scheduler done'));
    }

    public function failedRunDoesNotStopIt(UnitTester $I) : void
    {
        $output = $this->run($I, 'false', 2);

        $I->assertSame(2, substr_count($output, 'scheduler failed, next call in 0s'));
    }

    public function theDefaultCommandIsTheSchedulerEveryMinuteAndComposeStartsIt(UnitTester $I) : void
    {
        $script = (string) file_get_contents(dirname(__DIR__, 2) . '/bin/scheduler.sh');
        $compose = (string) file_get_contents(dirname(__DIR__, 2) . '/docker-compose.yml');

        $I->assertStringContainsString('console scheduler:run --no-interaction}', $script);
        $I->assertStringContainsString('${SCHEDULER_INTERVAL:-60}', $script);
        $I->assertStringContainsString('% interval', $script, 'The calls are aligned to the start of the minute.');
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
                'SCHEDULER_COMMAND' => $command,
                'SCHEDULER_RUNS' => (string) $runs,
                'SCHEDULER_INTERVAL' => '0',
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
