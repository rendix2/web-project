<?php declare(strict_types=1);

namespace Tests\Integration;

use Contributte\FormsBootstrap\BootstrapForm;
use Contributte\FormsBootstrap\Enums\BootstrapVersion;
use Nette\DI\Container;
use Tests\Support\IntegrationTester;

/**
 * Every container switches the forms to Bootstrap 5 when it starts (App\DI\ServicesExtension): no presenter does it itself.
 */
class BootstrapVersionCest
{
    public function theStartOfTheContainerSwitchesTheFormsToBootstrapFive(IntegrationTester $I) : void
    {
        BootstrapForm::switchBootstrapVersion(BootstrapVersion::V4);

        $I->grabService(Container::class)->initialize();

        $I->assertSame(BootstrapVersion::V5, BootstrapForm::getBootstrapVersion());
    }
}
