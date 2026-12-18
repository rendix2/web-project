<?php declare(strict_types=1);

namespace Tests\Unit;

use Tests\Support\UnitTester;

/**
 * Every test of the suite Mutation says WHAT it watches and WHY nothing did before (AGENTS.md "Mutation testing"): the file of app/
 * it protects (it must exist), why the earlier tests missed it and when it was found. Without that the suite becomes a heap of
 * tests nobody can place, and a test that turned into a natural part of a feature cannot be recognised and moved to its Cest.
 */
class MutationTestsAreDocumentedCest
{
    public function everyTestNamesWhatItProtectsWhyItWasMissedAndWhen(UnitTester $I) : void
    {
        $root = dirname(__DIR__, 2);
        $files = glob($root . '/tests/Mutation/*Cest.php');
        $I->assertNotFalse($files);
        $problems = [];

        foreach ($files as $file) {
            $source = (string) file_get_contents($file);
            $name = basename($file);

            if (preg_match('~^ \* Target: (app/\S+\.php)$~m', $source, $target) !== 1) {
                $problems[] = $name . ': no line " * Target: app/....php"';
            } elseif (!is_file($root . '/' . $target[1])) {
                $problems[] = $name . ': the target ' . $target[1] . ' does not exist';
            }

            if (preg_match('~^ \* Missed because: \S.{20,}~m', $source) !== 1) {
                $problems[] = $name . ': no line " * Missed because: ..." (at least 20 characters)';
            }

            if (preg_match('~^ \* Found: \d{4}-\d{2}-\d{2}\b~m', $source) !== 1) {
                $problems[] = $name . ': no line " * Found: YYYY-MM-DD ..."';
            }
        }

        $I->assertSame([], $problems, "A test of the suite Mutation is not documented:\n" . implode("\n", $problems));
    }

    public function theSuiteIsNotEmpty(UnitTester $I) : void
    {
        $files = glob(dirname(__DIR__, 2) . '/tests/Mutation/*Cest.php');
        $I->assertNotFalse($files);
        $I->assertNotSame([], $files, 'The guard above passes for an empty suite: the tests moved away?');
    }
}
