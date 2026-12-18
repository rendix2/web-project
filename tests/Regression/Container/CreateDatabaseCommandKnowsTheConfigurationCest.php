<?php declare(strict_types=1);

namespace Tests\Regression\Container;

use App\ConsoleModule\Commands\CreateDatabaseCommand;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\Support\RegressionTester;

/**
 * The command that creates the database reads the configuration.
 *
 * Symptom: `make db` failed: the command read an empty configuration.
 * Cause: `di: export: parameters: no` stopped exporting the parameters to the container, so `getParameters()` was empty.
 * Fix: a value reaches a class as a constructor argument set in `ServicesExtension`.
 * Found: 2026-12-02
 * Fails without the fix: the command would not find the database name and the exit code would not be 0; not re-run against the old code.
 */
class CreateDatabaseCommandKnowsTheConfigurationCest
{
    public function theCommandKnowsTheDatabaseOfTheConfiguration(RegressionTester $I) : void
    {
        $tester = new CommandTester($I->grabService(CreateDatabaseCommand::class));

        $I->assertSame(0, $tester->execute([]), $tester->getDisplay());
        $I->assertStringContainsString('already exists', $tester->getDisplay());
    }
}
