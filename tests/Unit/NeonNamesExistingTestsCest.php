<?php declare(strict_types=1);

namespace Tests\Unit;

use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use Nette\Utils\Strings;
use Tests\Support\UnitTester;

/**
 * A comment or a message of the PHPStan configuration that names a test names one that exists. From bb, where the file copied from
 * here named guards it did not have.
 */
class NeonNamesExistingTestsCest
{
    public function everyNamedTestExists(UnitTester $I) : void
    {
        $root = dirname(__DIR__, 2);
        $existing = [];

        foreach (Finder::findFiles('*Cest.php', '*Test.php')->from($root . '/tests') as $file) {
            $existing[] = $file->getBasename('.php');
        }

        $named = array_column(Strings::matchAll(FileSystem::read($root . '/phpstan.disallowed.neon'), '~\\b([A-Z]\\w+(?:Cest|Test))\\b~'), 1);

        $I->assertNotEmpty($named);
        $I->assertSame([], array_values(array_unique(array_diff($named, $existing))));
    }
}
