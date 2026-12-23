<?php declare(strict_types=1);

namespace Tests\Unit;

use Nette\Utils\FileSystem;
use Tests\Support\UnitTester;

/**
 * CI builds the web image with the layers of the GitHub Actions cache. Without `pull: true` the base image `php:8.5-apache` stayed at
 * the PHP of the cached layers (8.5.13), and `composer install` failed on the conflict of roave/security-advisories with that PHP
 * (2026-12-23, found by the reviewer: CI of 6841bdd was red in the step "Composer install").
 */
class CiBuildsTheImageFromAFreshBaseCest
{
    public function theBuildPullsTheBaseImage(UnitTester $I) : void
    {
        $action = FileSystem::read(dirname(__DIR__, 2) . '/.github/actions/containers/action.yml');

        $I->assertStringContainsString('docker/bake-action', $action);
        $I->assertMatchesRegularExpression('~^\s+pull: true\s*$~m', $action, 'The bake step must pull the newest base image.');
    }
}
