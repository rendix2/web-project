<?php declare(strict_types=1);

namespace Tests\Unit;

use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use Nette\Utils\Strings;
use Tests\Support\UnitTester;

/**
 * From alfred. PostgreSQL silently cuts an identifier after 63 bytes: a longer index / foreign key name is not the name in
 * the database (and two long names can become the same one). The names are read from the sources (entities, migrations),
 * the database itself already has them cut, so a test of the database could not see it.
 */
class DatabaseNamesFitCest
{
    private const int POSTGRESQL_MAX_IDENTIFIER_LENGTH = 63;

    public function indexAndForeignKeyNamesFitIntoPostgresql(UnitTester $I) : void
    {
        $names = $this->names(dirname(__DIR__, 2) . '/app');

        $I->assertNotEmpty($names, 'No index or foreign key name found: the scan is broken.');

        $tooLong = array_values(
            array_filter(
                $names,
                static fn (string $name) : bool => strlen($name) > self::POSTGRESQL_MAX_IDENTIFIER_LENGTH,
            ),
        );

        $I->assertSame([], $tooLong, 'Names longer than ' . self::POSTGRESQL_MAX_IDENTIFIER_LENGTH . ' characters.');
    }

    /**
     * @return list<string> every K__ / UK__ / FK__ name written in the PHP files under $directory
     */
    private function names(string $directory) : array
    {
        $names = [];

        foreach (Finder::findFiles('*.php')->from($directory) as $file) {
            $found = Strings::matchAll(FileSystem::read($file->getPathname()), '~\b(?:UK|FK|K)__\w+~');
            foreach ($found as $match) {
                $names[] = $match[0];
            }
        }

        return array_values(array_unique($names));
    }
}
