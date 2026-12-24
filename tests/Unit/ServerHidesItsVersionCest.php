<?php declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use Nette\Utils\Strings;
use Tests\Support\UnitTester;

/**
 * The server does not tell what it runs and shows no PHP errors: the settings of the images (php.ini is copied into both).
 */
class ServerHidesItsVersionCest
{
    public function phpIsQuiet(UnitTester $I) : void
    {
        $ini = parse_ini_file(dirname(__DIR__, 2) . '/.docker/web/config/php.ini', false, INI_SCANNER_RAW);
        $I->assertIsArray($ini);

        $settings = ['expose_php', 'display_errors', 'display_startup_errors'];

        foreach ($settings as $setting) {
            $I->assertSame('Off', $ini[$setting] ?? null, $setting);
        }
    }

    /**
     * Off in php.ini is not enough when something read later turns it on: another ini file, a directive of Apache or of .htaccess.
     */
    public function nothingTurnsTheDisplayOfErrorsOn(UnitTester $I) : void
    {
        $root = dirname(__DIR__, 2);
        $files = [$root . '/www/.htaccess'];

        foreach (Finder::findFiles('*.ini', '*.conf', '*Dockerfile', 'dev-entrypoint')->from($root . '/.docker/web') as $file) {
            $files[] = $file->getPathname();
        }

        foreach ($files as $file) {
            $match = Strings::match(FileSystem::read($file), '~^[^#;\n]*display(_startup)?_errors["\']?\s*[= ]\s*["\']?(On|1|true|yes|stdout|stderr)\b~mi');

            $I->assertNull($match, $file);
        }

        $I->assertGreaterThan(3, count($files));
    }

    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('images')]
    public function theImageHidesTheVersionOfApache(UnitTester $I, Example $example) : void
    {
        $dockerfile = $example[0];
        assert(is_string($dockerfile));

        $content = (string) file_get_contents(dirname(__DIR__, 2) . '/.docker/web/' . $dockerfile);

        $I->assertStringContainsString('RUN a2enconf zz-hide-version', $content);
        $I->assertStringContainsString('COPY ./.docker/web/config/php.ini', str_replace('COPY .docker', 'COPY ./.docker', $content));
    }

    /**
     * @return list<list<string>>
     */
    protected function images() : array
    {
        return [['Dockerfile'], ['prod.Dockerfile']];
    }
}
