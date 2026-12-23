<?php declare(strict_types=1);

namespace Tests\Unit;

use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use Nette\Utils\Strings;
use Tests\Support\UnitTester;

/**
 * The application never asks "am I a test": the environment decides (a configuration file, a switch of its own), never a flag in the code.
 * (From alfred: `BotFlow::$isTest` made /cron.money call the real API in CI because one endpoint never set it.)
 */
class NoIsTestFlagCest
{
    public function theApplicationDoesNotKnowTheTestMode(UnitTester $I) : void
    {
        $root = dirname(__DIR__, 2);
        $found = [];
        $scanned = 0;

        foreach (Finder::findFiles('*.php')->from($root . '/app') as $file) {
            $scanned++;

            if (Strings::match(FileSystem::read($file->getPathname()), '~\bisTest\b|\bTEST_USER_AGENT\b|\bHTTP_USER_AGENT\b~') !== null) {
                $found[] = substr($file->getPathname(), strlen($root) + 1);
            }
        }

        $I->assertGreaterThan(50, $scanned, 'The scan did not find the sources.');
        $I->assertSame([], $found, 'Do not branch on "is this a test" or on the User-Agent: give the service a switch in the configuration.');
    }
}
