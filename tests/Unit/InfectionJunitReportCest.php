<?php declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Nette\Utils\FileSystem;
use Nette\Utils\Random;
use Tests\Support\UnitTester;

/**
 * bin/infection-junit.php stops `make infection` on a report it cannot use, and leaves it as it was. Before, an invalid XML (raw
 * bytes of a data provider example in the name of a test) was only warned about and an empty document was saved over it.
 */
class InfectionJunitReportCest
{
    private string $directory;

    public function _before() : void
    {
        $this->directory = __DIR__ . '/../_output/infection-junit-' . Random::generate(8);
        FileSystem::createDir($this->directory . '/coverage-xml');
    }

    public function _after() : void
    {
        FileSystem::delete($this->directory);
    }

    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('unusableReports')]
    public function anUnusableReportIsAnErrorAndStaysAsItWas(UnitTester $I, Example $example) : void
    {
        [$report, $message] = [$example[0], $example[1]];
        assert(is_string($report) && is_string($message));
        $file = $this->directory . '/junit.xml';
        FileSystem::write($file, $report);

        [$code, $errors] = $this->run($file);

        $I->assertSame(1, $code);
        $I->assertStringContainsString($message, $errors);
        $I->assertSame($report, FileSystem::read($file));
    }

    public function everyTestGetsTheTimeOfItsWholeClass(UnitTester $I) : void
    {
        $file = $this->directory . '/junit.xml';
        FileSystem::write(
            $file,
            '<testsuites><testcase class="A" time="1"/><testcase class="A" time="2"/><testcase class="B" time="4"/></testsuites>',
        );

        [$code, $errors] = $this->run($file);

        $I->assertSame([0, ''], [$code, $errors]);
        $I->assertStringContainsString(
            '<testcase class="A" time="3"/><testcase class="A" time="3"/><testcase class="B" time="4"/>',
            FileSystem::read($file),
        );
    }

    /**
     * @return list<array{string, string}>
     */
    protected function unusableReports() : array
    {
        return [
            // no raw bytes in an example: it becomes a part of the name of the test and breaks the report of this very run
            ['<testsuites><testcase></testsuites>', 'is not valid XML (line 1:'],
            ['', 'is not valid XML'],
            ['<testsuites/>', 'No testcase in the report'],
        ];
    }

    /**
     * @return array{int, string} the exit code and the error output of the script
     */
    private function run(string $report) : array
    {
        $command = [PHP_BINARY, __DIR__ . '/../../bin/infection-junit.php', $report];
        $process = proc_open($command, [2 => ['pipe', 'w']], $pipes);
        assert($process !== false);
        $errors = (string) stream_get_contents($pipes[2]);
        fclose($pipes[2]);

        return [proc_close($process), $errors];
    }
}
