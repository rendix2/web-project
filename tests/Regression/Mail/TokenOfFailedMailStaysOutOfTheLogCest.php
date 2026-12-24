<?php declare(strict_types=1);

namespace Tests\Regression\Mail;

use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use Nette\Utils\Process;
use Nette\Utils\Random;
use Tests\Support\RegressionTester;

/**
 * The report of a failed mail holds no token.
 *
 * Symptom: with the mail server down, the exception report of Tracy in log/ had the whole link with a valid token of a password reset.
 * Cause: the arguments of the calls in the trace (the message, the parameters of its template) are dumped into the report;
 * #[SensitiveParameter] does not cover a secret inside another value, and Tracy itself switches `zend.exception_ignore_args` off.
 * Fix: `Bootstrap::boot()` switches it back on after `enableTracy()`, outside the debug mode.
 * Found: 2026-12-24, after bb found a reset link stored with the body of the mail.
 * Fails without the fix: the report of the example without NETTE_DEBUG contains the secret.
 */
class TokenOfFailedMailStaysOutOfTheLogCest
{
    /**
     * The debug mode is the control: the same call with the arguments kept, so a report that never shows them does not pass the test.
     *
     * @param Example<int, string|bool> $example
     */
    #[DataProvider('modes')]
    public function theArgumentsAreInTheReportOnlyInTheDebugMode(RegressionTester $I, Example $example) : void
    {
        [$debug, $shown] = [$example[0], $example[1]];
        assert(is_string($debug) && is_bool($shown));
        $root = dirname(__DIR__, 3);
        $directory = $root . '/temp/tracy-report-' . Random::generate(8);
        FileSystem::createDir($directory);

        try {
            $process = Process::runExecutable(
                PHP_BINARY,
                [$root . '/tests/Support/Tracy/log-exception-with-secret.php'],
                env: [
                    'NETTE_DEBUG' => $debug,
                    'APP_TEST_DB' => '1',
                    'REPORT_DIR' => $directory,
                ] + getenv(),
                directory: $root,
            );
            $process->wait();
            $secret = $process->getStdOutput();
            $reports = '';

            foreach (Finder::findFiles('exception*')->in($directory) as $file) {
                $reports .= FileSystem::read($file->getPathname());
            }

            $I->assertSame(64, strlen($secret), $process->getStdError());
            $I->assertStringContainsString('The mail server is down.', $reports);
            $I->assertSame($shown, str_contains($reports, $secret));
        } finally {
            FileSystem::delete($directory);
        }
    }

    /**
     * NETTE_DEBUG and whether the argument is in the report.
     *
     * @return array<string, array{0: string, 1: bool}>
     */
    protected function modes() : array
    {
        return [
            'production' => ['0', false],
            'debug mode' => ['1', true],
        ];
    }
}
