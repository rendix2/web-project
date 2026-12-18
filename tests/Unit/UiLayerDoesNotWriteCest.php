<?php declare(strict_types=1);

namespace Tests\Unit;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\Support\UnitTester;

/**
 * The facades are the one place that changes data and decides what may be changed: a presenter, a control or a grid asks a facade and shows its
 * answer. Nothing in `app/UI` saves, deletes, opens a transaction or asks "is this the last administrator" itself - every such copy was once a place
 * where the rule could be forgotten (the list of the administration deleted an account without the traces it leaves, a role was taken from the last
 * administrator by a check in a grid).
 */
class UiLayerDoesNotWriteCest
{
    public function nothingInTheUiLayerWritesOrDecidesOnItsOwn(UnitTester $I) : void
    {
        $directory = dirname(__DIR__, 2) . '/app/UI';
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
        $forbidden = [
            'em->persist(' => 'save through a facade',
            'em->flush(' => 'save through a facade',
            'em->remove(' => 'delete through a facade',
            '->isLast(' => 'the last administrator is asked by the facade that changes the account',
            'wrapInTransaction(' => 'a transaction belongs to a facade',
        ];
        $queryWrites = '~->(?:delete|update)\(\s*[\w\\\\]+::class~';
        $violations = [];

        foreach ($files as $file) {
            assert($file instanceof SplFileInfo);

            if ($file->getExtension() !== 'php') {
                continue;
            }

            $lines = file($file->getPathname());

            foreach ($lines === false ? [] : $lines as $number => $line) {
                $where = substr($file->getPathname(), strlen($directory) + 1) . ':' . ($number + 1);

                foreach ($forbidden as $needle => $instead) {
                    if (str_contains($line, $needle)) {
                        $violations[] = $where . ' ' . rtrim($needle, '(') . ' - ' . $instead;
                    }
                }

                if (preg_match($queryWrites, $line) === 1) {
                    $violations[] = $where . ' a bulk delete / update - through a facade';
                }
            }
        }

        $I->assertSame([], $violations, 'The UI layer writes or decides on its own.');
    }

    public function theUiLayerHoldsNoServices(UnitTester $I) : void
    {
        $directory = dirname(__DIR__, 2) . '/app/UI';
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
        $violations = [];

        foreach ($files as $file) {
            assert($file instanceof SplFileInfo);

            if ($file->getExtension() !== 'php') {
                continue;
            }

            $source = file_get_contents($file->getPathname());

            if ($source !== false && preg_match('~^class\s+\w*(?:Service|Facade)\b~m', $source) === 1) {
                $violations[] = substr($file->getPathname(), strlen($directory) + 1);
            }
        }

        // the service of the variables every template gets is a part of the presentation itself
        $violations = array_values(array_diff($violations, ['TemplateVariablesService.php']));

        $I->assertSame([], $violations, 'A service or a facade belongs to app/Service or app/Model/Facade, not to the UI layer.');
    }
}
