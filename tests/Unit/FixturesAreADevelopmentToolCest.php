<?php declare(strict_types=1);

namespace Tests\Unit;

use Nette\Utils\FileSystem;
use Nette\Utils\Json;
use Tests\Support\UnitTester;

/**
 * The fixtures create accounts with known passwords: production has neither the package nor the command (app:create-admin makes
 * the first administrator there).
 */
class FixturesAreADevelopmentToolCest
{
    public function productionHasNoFixtures(UnitTester $I) : void
    {
        $root = __DIR__ . '/../..';
        $composer = Json::decode(FileSystem::read($root . '/composer.json'), forceArrays: true);
        assert(is_array($composer) && is_array($composer['require']) && is_array($composer['require-dev']));

        $I->assertArrayNotHasKey('nettrine/fixtures', $composer['require']);
        $I->assertArrayHasKey('nettrine/fixtures', $composer['require-dev']);

        $files = ['config/common.neon', 'config/services.neon', 'config/ext/nettrine.neon', 'config/env/prod.neon.dist'];

        foreach ($files as $file) {
            $I->assertStringNotContainsString('FixturesExtension', FileSystem::read($root . '/' . $file), $file);
        }
    }
}
