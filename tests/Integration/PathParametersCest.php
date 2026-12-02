<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Core\MailTemplateDirectories;
use Tests\Support\IntegrationTester;

class PathParametersCest
{
    /**
     * Regression 2026-12-02: the test container got `%tempDir%/mails` literally and wrote into a directory of that name.
     * (The parameters are not exported to the container, so a service that gets paths is asked.)
     */
    public function thePathsOfTheTestContainerAreRealPaths(IntegrationTester $I) : void
    {
        $directories = $I->grabService(MailTemplateDirectories::class);

        $I->assertDirectoryExists($directories->registration);
        $I->assertDirectoryExists($directories->changeEmail);
        $I->assertDirectoryExists($directories->forgetPassword);
        $I->assertDirectoryDoesNotExist(dirname(__DIR__, 2) . '/%tempDir%');
    }
}
