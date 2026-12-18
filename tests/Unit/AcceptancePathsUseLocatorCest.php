<?php declare(strict_types=1);

namespace Tests\Unit;

use Tests\Support\UnitTester;

/**
 * No hand written CSS selector either (`'#frm-loginForm'`, `'.card'`, `'table tr[data-id]'`): `Locator::find()`,
 * `Locator::firstElement()` ... build it (a CSS selector inside them is fine; JavaScript in executeJS() is not a path).
 *
 * A path in an Acceptance test (and in the suites Smoke, Negative, Security, Performance, written after it: the older Integration / Regression / Mutation tests are converted when they are touched) is written with `Codeception\Util\Locator` (`Locator::find('button', ['name' => 'login'])`,
 * `Locator::firstElement('table > tbody > tr')`, `Locator::combine(...)`), not as a raw XPath string (`'//button[@name="login"]'`):
 * the Locator is readable, escapes the values and is one way to write a path everywhere. (The DomCrawler adapters of the Functional
 * tests, `tests/Support/Grid`, parse HTML and are not an Acceptance path.)
 */
class AcceptancePathsUseLocatorCest
{
    /** the tests that browse the application (Functional parses the HTML with DomCrawler adapters and is not here) */
    private const array DIRECTORIES = ['Acceptance', 'Support/Step', 'Smoke', 'Negative', 'Security', 'Performance', 'E2E'];

    /** a literal that starts like an id / a class, or an element method whose first argument has CSS syntax */
    private const string CSS_PATTERN = '~(?<!querySelector\()(?<!querySelectorAll\()[\'"][#.][A-Za-z_]'
        . '|->(?:click|doubleClick|see|dontSee|seeElement|dontSeeElement|waitForElement\w*|grab\w+From|grabMultiple|moveMouseOver|scrollTo)'
        . '\(\s*(?:\'[^\'\n]*(?:\[| > |#)[^\'\n]*\'|"[^"\n]*(?:\[| > |#)[^"\n]*")~';

    public function noAcceptanceTestWritesRawCss(UnitTester $I) : void
    {
        $violations = $this->violations($I, self::CSS_PATTERN);

        $I->assertSame([], $violations, "Write the selector with Codeception\\Util\\Locator, not as a CSS string:\n" . implode("\n", $violations));
    }

    public function noAcceptanceTestWritesRawXpath(UnitTester $I) : void
    {
        // a string literal that starts with `//`, `(//`, `./` or `.//` is an XPath
        $violations = $this->violations($I, '~[\'"]\(?\.?//~');

        $I->assertSame([], $violations, "Write the path with Codeception\\Util\\Locator, not as an XPath string:\n" . implode("\n", $violations));
    }

    /**
     * @return list<string> file:line of every match in the Acceptance tests and their steps
     */
    private function violations(UnitTester $I, string $pattern) : array
    {
        $root = dirname(__DIR__);
        $violations = [];
        $scanned = 0;

        foreach (self::DIRECTORIES as $directory) {
            if (!is_dir($root . '/' . $directory)) {
                continue;
            }

            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $directory, \FilesystemIterator::SKIP_DOTS));

            foreach ($files as $file) {
                if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                    continue;
                }

                $scanned++;
                $content = (string) file_get_contents($file->getPathname());

                if ((int) preg_match_all($pattern, $content, $matches, PREG_OFFSET_CAPTURE) > 0) {
                    foreach ($matches[0] as [, $offset]) {
                        $violations[] = substr($file->getPathname(), strlen($root) + 1) . ':' . (substr_count(substr($content, 0, $offset), "\n") + 1);
                    }
                }
            }
        }

        $I->assertGreaterThan(0, $scanned, 'The scan did not find the Acceptance tests.');

        return $violations;
    }
}
