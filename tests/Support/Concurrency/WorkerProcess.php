<?php declare(strict_types=1);

namespace Tests\Support\Concurrency;

use PDO;
use RuntimeException;

/**
 * One worker (worker.php) running the action of a job in its own PHP process. The name of the process is its `application_name` in
 * PostgreSQL, so the test sees from pg_stat_activity that the worker WAITS for a lock (waitUntilBlocked) instead of guessing a time.
 */
final class WorkerProcess
{
    private readonly string $name;

    private readonly PDO $monitor;

    private readonly mixed $process;

    private readonly mixed $stdout;

    private readonly mixed $stderr;

    private string $output;

    private string $errors;

    private ?int $exitCode;

    /**
     * @param array<string, mixed> $job the action and its arguments (see worker.php)
     * @param PDO $monitor a connection that may read pg_stat_activity
     */
    public function __construct(string $name, array $job, PDO $monitor)
    {
        $this->name = $name;
        $this->monitor = $monitor;
        $this->output = '';
        $this->errors = '';
        $this->exitCode = null;

        $environment = array_merge(
            getenv(),
            [
                'APP_TEST_DB' => '1',
                'PGAPPNAME' => $name,
            ],
        );
        $command = [PHP_BINARY, __DIR__ . '/worker.php'];
        $pipes = [];
        $process = proc_open(
            $command,
            [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes,
            dirname(__DIR__, 3),
            $environment,
        );

        if ($process === false) {
            throw new RuntimeException('The worker ' . $name . ' did not start.');
        }

        fwrite($pipes[0], json_encode($job, JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $this->process = $process;
        $this->stdout = $pipes[1];
        $this->stderr = $pipes[2];
    }

    /**
     * True when the worker has booted, started its action and now waits for a lock somebody holds.
     */
    public function waitUntilBlocked(float $seconds) : bool
    {
        $statement = $this->monitor
            ->prepare(
                "SELECT count(*) FROM pg_stat_activity WHERE application_name = :name AND wait_event_type = 'Lock'",
            );

        return $this->waitFor(
            function () use ($statement) : bool {
                $statement->execute(['name' => $this->name]);

                return (int) $statement->fetchColumn() > 0;
            },
            $seconds,
        );
    }

    public function waitForExit(float $seconds) : bool
    {
        return $this->waitFor(fn () : bool => $this->hasExited(), $seconds);
    }

    /**
     * True when the worker ended, or waits for a lock (it has gone as far as it can): what the next step of a test has to know.
     */
    public function waitUntilExitedOrBlocked(float $seconds) : bool
    {
        return $this->waitFor(fn () : bool => $this->hasExited() || $this->waitUntilBlocked(0.0), $seconds);
    }

    /**
     * The answer of the action: ['result' => 'Changed'] or ['exception' => class, 'message' => text].
     *
     * @return array<string, string>
     */
    public function answer() : array
    {
        if (!$this->hasExited()) {
            throw new RuntimeException('The worker ' . $this->name . ' has not ended yet.');
        }

        $lines = array_values(array_filter(explode("\n", $this->output), fn (string $line) : bool => $line !== ''));
        $last = $lines === [] ? '' : $lines[count($lines) - 1];
        $answer = json_decode($last, true);

        if ($this->exitCode !== 0 || !is_array($answer)) {
            throw new RuntimeException('The worker ' . $this->name . ' failed (' . ($this->exitCode ?? '') . '): ' . $this->output . $this->errors);
        }

        $strings = [];

        foreach ($answer as $key => $value) {
            $strings[(string) $key] = is_scalar($value) ? (string) $value : '';
        }

        return $strings;
    }

    private function hasExited() : bool
    {
        // the pipes are closed with the process: after the exit there is nothing more to read
        if ($this->exitCode !== null) {
            return true;
        }

        assert(is_resource($this->stdout) && is_resource($this->stderr) && is_resource($this->process));
        $this->output .= (string) stream_get_contents($this->stdout);
        $this->errors .= (string) stream_get_contents($this->stderr);

        $status = proc_get_status($this->process);

        if ($status['running']) {
            return false;
        }

        $this->output .= (string) stream_get_contents($this->stdout);
        $this->errors .= (string) stream_get_contents($this->stderr);
        $this->exitCode = $status['exitcode'];
        proc_close($this->process);

        return true;
    }

    /**
     * @param callable(): bool $condition
     */
    private function waitFor(callable $condition, float $seconds) : bool
    {
        $until = microtime(true) + $seconds;

        do {
            if ($condition()) {
                return true;
            }

            usleep(20000);
        } while (microtime(true) < $until);

        return false;
    }
}
