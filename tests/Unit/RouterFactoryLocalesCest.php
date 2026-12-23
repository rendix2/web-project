<?php declare(strict_types=1);

namespace Tests\Unit;

use App\Core\RouterFactory;
use Nette\Neon\Neon;
use Nette\Utils\FileSystem;
use Tests\Support\UnitTester;

/**
 * The locales the routes accept (`RouterFactory::LOCALES`) are the whitelist of contributte/translation (config/ext/translation.neon).
 */
class RouterFactoryLocalesCest
{
    public function theRoutesAcceptTheLocalesOfTheTranslationWhitelist(UnitTester $I) : void
    {
        $config = Neon::decode(FileSystem::read(dirname(__DIR__, 2) . '/config/ext/translation.neon'));
        $I->assertIsArray($config);
        $translation = $config['translation'] ?? null;
        $I->assertIsArray($translation);
        $locales = $translation['locales'] ?? null;
        $I->assertIsArray($locales);

        $whitelist = $locales['whitelist'] ?? null;
        $I->assertIsArray($whitelist);
        $I->assertEqualsCanonicalizing($whitelist, RouterFactory::LOCALES);
    }
}
