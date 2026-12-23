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

        foreach (Finder::findFiles('*.php')->from($directory) as $file) {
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

    /**
     * Every rule of the fixture config has at least one marked line for each identifier it reports: a deleted `// expect:` mark (or a
     * fixture that was rewritten, e.g. by rector) would otherwise leave the rule unwatched and the test above green.
     */
    public function everyRuleHasMarkedLineForEachOfItsIdentifiers(UnitTester $I) : void
    {
        $directory = dirname(__DIR__) . '/Support/Data/code-rules';
        $marked = [];

        foreach (Finder::findFiles('*.php')->from($directory) as $file) {
            foreach (Strings::matchAll(FileSystem::read($file->getPathname()), '~(?:/\*\* |// )expect: ([A-Za-z.]+)~') as $match) {
                $marked[$match[1]] = true;
            }
        }

        $rules = Strings::matchAll(FileSystem::read($directory . '/neon.neon'), '~App\\\\PHPStan\\\\Rules\\\\(\w+)~');
        $I->assertNotSame([], $rules, 'The config names no rule.');
        $missing = [];

        foreach ($rules as $rule) {
            $source = FileSystem::read(dirname(__DIR__, 2) . '/app/PHPStan/Rules/' . $rule[1] . '.php');
            $identifiers = Strings::matchAll($source, "~->identifier\\('([A-Za-z.]+)'\\)~");
            $I->assertNotSame([], $identifiers, $rule[1] . ' reports no identifier: the guard would watch nothing.');

            foreach ($identifiers as $identifier) {
                if (!isset($marked[$identifier[1]])) {
                    $missing[] = $rule[1] . ': ' . $identifier[1];
                }
            }
        }

        $I->assertSame([], $missing, 'A rule without a marked line in tests/Support/Data/code-rules (// expect: <identifier>).');
    }
}
