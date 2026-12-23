<?php declare(strict_types=1);

namespace Tests\Unit;

use Nette\Utils\Strings;
use Tests\Support\UnitTester;

/**
 * No hand written CSS selector either (`'#frm-loginForm'`, `'.card'`, `'table tr[data-id]'`): `Locator::find()`,
 * `Locator::firstElement()` ... build it. A CSS selector inside `firstElement()` and the like is NOT the rule either (decided by the user 2026-12-23: `Locator::find()` everywhere, only a bare element name is fine there); the places `find()` cannot express yet are counted in NOT_YET, a list that only shrinks (JavaScript in executeJS() is not a path).
 *
 * A path in an Acceptance test (and in the suites Smoke, Negative, Security, Performance, written after it: the older Integration / Regression / Mutation tests are converted when they are touched) is written with `Codeception\Util\Locator` (`Locator::find('button', ['name' => 'login'])`,
 * `Locator::firstElement('table > tbody > tr')`, `Locator::combine(...)`), not as a raw XPath string (`'//button[@name="login"]'`):
 * the Locator is readable, escapes the values and is one way to write a path everywhere. (The DomCrawler adapters of the Functional
 * tests, `tests/Support/Grid`, parse HTML and are not an Acceptance path.)
 */
class AcceptancePathsUseLocatorCest
{
    /** the suites that only browse the application: every literal that looks like an id / a class is a selector */
    private const array BROWSER_DIRECTORIES = ['Acceptance', 'Support/Step', 'Smoke', 'Negative', 'Security', 'Performance', 'E2E'];

    /**
     * the suites that read pages in the process of the test (decided by the user 2026-12-22: Locator everywhere): a string is a selector
     * only where a method takes one, so a file name like '.json' is left alone (`Support/Grid` adapters are not paths)
     */
    private const array PROCESS_DIRECTORIES = ['Functional', 'Integration', 'Regression', 'Mutation', 'Mail', 'Concurrency'];

    /** the selector argument of the page methods written as a string: `see($text, 'table')`, `seeElement('[data-x]')` */
    private const string CALL_PATTERN = '~\$I->(?:see|dontSee)\((?:[^;\n]*?), [\'"][^\'"\n]+[\'"]\)'
        . '|\$I->(?:seeElement|dontSeeElement|seeCheckboxIsChecked|dontSeeCheckboxIsChecked|checkOption|grabValueFrom|grabAttributeFrom|grabTextFrom)'
        . '\(\s*[\'"]'
        . '|\$I->(?:submitForm|seeNumberOfElements)\(\s*[\'"][^\'"\n]*(?:[#.\[]| > )~';

    /** a literal that starts like an id / a class, or an element method whose first argument has CSS syntax */
    private const string CSS_PATTERN = '~(?<!querySelector\()(?<!querySelectorAll\()[\'"][#.][A-Za-z_]'
        . '|->(?:click|doubleClick|see|dontSee|seeElement|dontSeeElement|waitForElement\w*|grab\w+From|grabMultiple|moveMouseOver|scrollTo)'
        . '\(\s*(?:\'[^\'\n]*(?:\[| > |#)[^\'\n]*\'|"[^"\n]*(?:\[| > |#)[^"\n]*")~';

    /**
     * more than an element name handed to a Locator method: `firstElement('table > tbody > tr')` is a hand written CSS selector too (decided
     * by the user 2026-12-23, from alfred a8828142). What `Locator::find()` cannot express yet is counted per file: a list that only shrinks
     * (a new place fails, a converted one fails until the number is lowered).
     */
    private const string WRAPPED_PATTERN = '~Locator::(?:find|firstElement|lastElement|contains|elementAt|combine)\(\s*'
        . '(?:\'[^\'\n]*[ >\[#.:][^\'\n]*\'|"[^"\n]*[ >\[#.:][^"\n]*")~';

    /** file => how many hand written selectors inside a Locator method are left */
    private const array NOT_YET = [
        'Acceptance/InlineEditKeepsRowsCest.php' => 3,
        'Acceptance/PasswordToggleCest.php' => 1,
        'E2E/AdministrationGridsCest.php' => 1,
        'Functional/AdminNavigationCest.php' => 2,
        'Functional/DatagridTranslationsCest.php' => 1,
        'Functional/FormIconsCest.php' => 2,
        'Functional/SecurityHeadersCest.php' => 1,
        'Integration/RegistrationSpamCest.php' => 1,
        'Integration/WebUserPagesCest.php' => 1,
        'Regression/Grid/FilterTextIsNotARegularExpressionCest.php' => 2,
        'Regression/Ui/NavigationMarksTheShownPageCest.php' => 5,
    ];

    public function noAcceptanceTestWritesRawCss(UnitTester $I) : void
    {
        $violations = array_merge(
            $this->violations($I, self::CSS_PATTERN, self::BROWSER_DIRECTORIES),
            $this->violations($I, self::CALL_PATTERN, self::PROCESS_DIRECTORIES),
        );

        $I->assertSame([], $violations, "Write the selector with Codeception\\Util\\Locator, not as a CSS string:\n" . implode("\n", $violations));
    }

    public function handWrittenCssInsideLocatorOnlyShrinks(UnitTester $I) : void
    {
        $found = [];

        foreach ($this->violations($I, self::WRAPPED_PATTERN, array_merge(self::BROWSER_DIRECTORIES, self::PROCESS_DIRECTORIES)) as $place) {
            $file = Strings::before($place, ':') ?? $place;
            $found[$file] = ($found[$file] ?? 0) + 1;
        }

        ksort($found);

        $I->assertSame(self::NOT_YET, $found, 'Write the selector with Locator::find() (NOT_YET only shrinks).');
    }

    public function noAcceptanceTestWritesRawXpath(UnitTester $I) : void
    {
        // a string literal that starts with `//`, `(//`, `./` or `.//` is an XPath
        $violations = $this->violations($I, '~[\'"]\(?\.?//~', array_merge(self::BROWSER_DIRECTORIES, self::PROCESS_DIRECTORIES));

        $I->assertSame([], $violations, "Write the path with Codeception\\Util\\Locator, not as an XPath string:\n" . implode("\n", $violations));
    }

    /**
     * @param list<string> $directories
     * @return list<string> file:line of every match in the tests of the directories
     */
    private function violations(UnitTester $I, string $pattern, array $directories) : array
    {
        $root = dirname(__DIR__);
        $violations = [];
        $scanned = 0;

        foreach ($directories as $directory) {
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
