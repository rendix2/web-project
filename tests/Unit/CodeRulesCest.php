<?php declare(strict_types=1);

namespace Tests\Unit;

use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use Nette\Utils\Json;
use Nette\Utils\Process;
use Nette\Utils\Strings;
use Tests\Support\UnitTester;

/**
 * Pins the PHPStan rules `NoNestedTernaryRule`, `NoMatchTrueRule`, `NoOwnStaticCallRule`, `NoPropertyDefaultRule`, `NoSystemTimeRule` (`app/PHPStan/Rules`). PHPStan runs on
 * `tests/Support/Data/code-rules/*.php`: a line with `// expect: <identifier>` is reported with exactly that identifier, every other
 * line is not reported (so the allowed forms of the fixtures are pinned too).
 *
 * @package Tests\Unit
 */
class CodeRulesCest
{
    public function theRulesReportExactlyTheMarkedLines(UnitTester $I) : void
    {
        $directory = dirname(__DIR__) . '/Support/Data/code-rules';

        $expected = [];

        foreach (Finder::findFiles('*.php')->in($directory) as $file) {
            foreach (explode("\n", FileSystem::read($file->getPathname())) as $index => $line) {
                // `// expect: x` marks its own line, `/** expect: x */` the line below it (a property: a member variable has no // comment)
                $match = Strings::match($line, '~(/\*\* |// )expect: ([A-Za-z.]+)~');

                if ($match !== null) {
                    $expected[$file->getFilename() . ':' . ($index + 1 + ($match[1] === '/** ' ? 1 : 0))][] = $match[2];
                }
            }
        }

        // the result cache of PHPStan does not notice a changed rule
        FileSystem::delete(dirname(__DIR__, 2) . '/temp/phpstan/code-rules');

        $process = Process::runExecutable(
            PHP_BINARY,
            [dirname(__DIR__, 2) . '/vendor/bin/phpstan', 'analyse', '-c', $directory . '/neon.neon', '--no-progress', '--error-format=json'],
            directory: dirname(__DIR__, 2),
            timeout: 300.0,
        );
        $process->wait();

        /** @var array{errors?: list<string>, files?: array<string, array{messages: list<array{line: int, message: string, identifier?: string}>}>} $report */
        $report = Json::decode($process->getStdOutput(), forceArrays: true);
        $I->assertSame([], $report['errors'] ?? [], 'PHPStan itself failed on the fixture: ' . $process->getStdError());

        $reported = [];

        foreach ($report['files'] ?? [] as $path => $file) {
            foreach ($file['messages'] as $message) {
                $reported[basename($path) . ':' . $message['line']][] = $message['identifier'] ?? $message['message'];
            }
        }

        ksort($reported);
        ksort($expected);

        $I->assertGreaterThan(5, count($expected), 'The fixture has no expectations.');
        $I->assertSame($expected, $reported, 'The rules do not report the marked lines (file:line => identifiers).');
    }
}
