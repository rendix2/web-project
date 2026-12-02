<?php declare(strict_types=1);

namespace Tests\Integration;

use App\ConsoleModule\Commands\CreateDatabaseCommand;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\Support\IntegrationTester;

class CreateDatabaseCommandCest
{
    /**
     * Regression 2026-12-02: with `di: export: parameters: no` the command read an empty configuration (`make db` failed).
     */
    public function theCommandKnowsTheDatabaseOfTheConfiguration(IntegrationTester $I) : void
    {
        $tester = new CommandTester($I->grabService(CreateDatabaseCommand::class));

        $I->assertSame(0, $tester->execute([]), $tester->getDisplay());
        $I->assertStringContainsString('already exists', $tester->getDisplay());
    }
}
