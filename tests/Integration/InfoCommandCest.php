<?php declare(strict_types=1);

namespace Tests\Integration;

use App\ConsoleModule\Commands\InfoCommand;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\Support\IntegrationTester;

class InfoCommandCest
{
    public function itPrintsPhpAndTheDatabaseButNoEnvironment(IntegrationTester $I) : void
    {
        $tester = new CommandTester($I->grabService(InfoCommand::class));
        putenv('INFO_COMMAND_SECRET=do-not-print-me');

        $tester->execute(['--phpinfo' => true]);

        $tester->assertCommandIsSuccessful();
        $display = $tester->getDisplay();
        $I->assertStringContainsString(PHP_VERSION, $display);
        $I->assertStringContainsString('memory_limit', $display);
        $I->assertStringNotContainsString('not reachable', $display);
        $I->assertStringNotContainsString('do-not-print-me', $display);

        putenv('INFO_COMMAND_SECRET');
    }
}
