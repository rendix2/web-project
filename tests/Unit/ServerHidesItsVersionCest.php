<?php declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Attribute\DataProvider;
use Codeception\Example;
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
