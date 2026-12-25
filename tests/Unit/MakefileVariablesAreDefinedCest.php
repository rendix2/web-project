<?php declare(strict_types=1);

namespace Tests\Unit;

use Nette\Utils\FileSystem;
use Nette\Utils\Strings;
use Tests\Support\UnitTester;

/**
 * A recipe uses only variables the Makefile defines: an undefined one is silently empty. From bb, where targets copied from here
 * used a variable it did not define.
 */
class MakefileVariablesAreDefinedCest
{
    /** built into make, or given to it (`make infection PART=...`, the SUITE of a sub-make) */
    private const array FromOutside = ['MAKE', 'CURDIR', 'RM', 'BASE', 'PART', 'KEEP', 'THREADS', 'FILTER', 'SUITE'];

    public function everyUsedVariableIsDefined(UnitTester $I) : void
    {
        $makefile = FileSystem::read(dirname(__DIR__, 2) . '/Makefile');
        $used = array_column(Strings::matchAll($makefile, '~(?<!\$)\$\(([A-Z_]+)\)~'), 1);
        $defined = array_column(Strings::matchAll($makefile, '~^([A-Z_]+)[ \t]*[:?]?=~m'), 1);

        $I->assertNotEmpty($used);
        $I->assertSame([], array_values(array_unique(array_diff($used, $defined, self::FromOutside))));
    }
}
