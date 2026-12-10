<?php declare(strict_types=1);

namespace Tests\Unit;

use Nette\Utils\FileSystem;
use Nette\Utils\Json;
use Nette\Utils\Process;
use Nette\Utils\Strings;
use Tests\Support\UnitTester;

/**
 * Pins `app/PHPStan/Rules/QueryBuilderStyleRule` (the shape of a QueryBuilder query, N+1 included: a join without its addSelect
 * leaves a lazy proxy). PHPStan runs on `tests/Support/Data/query-builder-style/Fixture.php`: a line with `// expect: <identifier>`
 * is reported with exactly that identifier, every other line is not reported.
 *
 * @package Tests\Unit
 */
class QueryBuilderStyleRuleCest
{
    public function theRuleReportsExactlyTheMarkedLines(UnitTester $I) : void
    {
        $directory = dirname(__DIR__) . '/Support/Data/query-builder-style';

        $expected = [];

        foreach (explode("\n", FileSystem::read($directory . '/Fixture.php')) as $index => $line) {
            $match = Strings::match($line, '~// expect: ([A-Za-z.]+)~');

            if ($match !== null) {
                $expected[$index + 1][] = $match[1];
            }
        }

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

        foreach ($report['files'] ?? [] as $file) {
            foreach ($file['messages'] as $message) {
                $reported[$message['line']][] = $message['identifier'] ?? $message['message'];
            }
        }

        ksort($reported);
        ksort($expected);

        $I->assertGreaterThan(5, count($expected), 'The fixture has no expectations.');
        $I->assertSame($expected, $reported, 'The rule does not report the marked lines (line => identifiers).');
    }
}
