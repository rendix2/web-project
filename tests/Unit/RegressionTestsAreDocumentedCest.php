<?php declare(strict_types=1);

namespace Tests\Unit;

use Tests\Support\UnitTester;

/**
 * Every test of the suite Regression tells the story of its bug (AGENTS.md "Regression tests"): the symptom, the cause, the fix, when
 * it was found and how it was checked that the test fails without the fix. A regression test nobody can place is deleted by the first
 * person who finds it in the way.
 */
class RegressionTestsAreDocumentedCest
{
    private const array LABELS = ['Symptom', 'Cause', 'Fix', 'Found', 'Fails without the fix'];

    public function everyTestTellsItsBug(UnitTester $I) : void
    {
        $files = glob(dirname(__DIR__) . '/Regression/*/*Cest.php');
        $I->assertNotFalse($files);
        $problems = [];

        foreach ($files as $file) {
            $source = (string) file_get_contents($file);

            foreach (self::LABELS as $label) {
                if (preg_match('~^ \* ' . preg_quote($label, '~') . ': \S.{9,}~m', $source) !== 1) {
                    $problems[] = basename($file) . ': no line " * ' . $label . ': ..." (at least 10 characters)';
                }
            }

            if (preg_match('~^ \* Found: \d{4}-\d{2}-\d{2}\b~m', $source) !== 1) {
                $problems[] = basename($file) . ': Found must start with a date YYYY-MM-DD';
            }
        }

        $I->assertSame([], $problems, "A test of the suite Regression is not documented:\n" . implode("\n", $problems));
    }

    public function theSuiteIsNotEmpty(UnitTester $I) : void
    {
        $files = glob(dirname(__DIR__) . '/Regression/*/*Cest.php');
        $I->assertNotFalse($files);
        $I->assertNotSame([], $files, 'The guard above passes for an empty suite: the tests moved away?');
    }
}
