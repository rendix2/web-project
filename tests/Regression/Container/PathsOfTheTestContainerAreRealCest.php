<?php declare(strict_types=1);

namespace Tests\Regression\Container;

use App\Core\MailTemplateDirectories;
use Tests\Support\RegressionTester;

/**
 * The paths of the test container are real directories.
 *
 * Symptom: the test container wrote the mails into a directory literally named `%tempDir%/mails`.
 * Cause: the config composed `%tempDir%/mails`; the parameters are not exported to the container (`di: export`), so the placeholder was never expanded.
 * Fix: paths are set only in `Bootstrap::parameters()` and reach a class as a constructor argument (`Core/MailTemplateDirectories`).
 * Found: 2026-12-02
 * Fails without the fix: the mail directories would not exist and a directory `%tempDir%` would appear in the project; not re-run against the old code.
 */
class PathsOfTheTestContainerAreRealCest
{
    public function thePathsOfTheTestContainerAreRealPaths(RegressionTester $I) : void
    {
        $directories = $I->grabService(MailTemplateDirectories::class);

        $I->assertDirectoryExists($directories->registration);
        $I->assertDirectoryExists($directories->changeEmail);
        $I->assertDirectoryExists($directories->forgetPassword);
        $I->assertDirectoryDoesNotExist(dirname(__DIR__, 3) . '/%tempDir%');
    }
}
