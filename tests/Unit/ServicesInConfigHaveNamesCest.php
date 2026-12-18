<?php declare(strict_types=1);

namespace Tests\Unit;

use Nette\Neon\Neon;
use Nette\Utils\Finder;
use Tests\Support\UnitTester;

/**
 * Every service written in a config file has a NAME (`pwned.cilician: Class`, never `- Class`): an anonymous service is numbered by the
 * container (`01`, `02` ...) and that is all the panel of Tracy, a stack trace or a `@service` reference can say about it
 * (decided by the user 2026-12-18). The services of app/DI/ServicesExtension are named by `prefix()`.
 */
class ServicesInConfigHaveNamesCest
{
    public function everyServiceOfEveryConfigIsNamed(UnitTester $I) : void
    {
        $anonymous = [];
        $files = Finder::findFiles('*.neon')->from(__DIR__ . '/../../config');

        foreach ($files as $file) {
            $config = Neon::decodeFile($file->getPathname());
            $services = is_array($config) ? ($config['services'] ?? []) : [];
            $services = is_array($services) ? $services : [];

            foreach (array_keys($services) as $key) {
                if (is_int($key)) {
                    $anonymous[] = $file->getPathname() . ': service #' . $key;
                }
            }
        }

        $I->assertSame([], $anonymous);
    }

    public function theSelfTestSeesAnAnonymousService(UnitTester $I) : void
    {
        $config = Neon::decode("services:\n    - Some\\Class\n    named: Other\\Class\n");

        $I->assertIsArray($config);
        $services = $config['services'];
        $I->assertIsArray($services);
        $I->assertSame([0, 'named'], array_keys($services));
    }
}
