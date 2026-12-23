<?php declare(strict_types=1);

namespace Tests\Unit;

use Nette\Utils\FileSystem;
use Tests\Support\UnitTester;

/**
 * The development containers write files as the owner of the project, not as root: the entrypoint gives www-data the owner's UID / GID,
 * and what passes by the entrypoint (the Makefile through `docker compose exec`, the scheduler) goes through `as-dev`. The production
 * image has none of it. The wiring only: what the scripts do is seen in a running container.
 */
class DevContainersWriteAsTheOwnerCest
{
    public function theDevelopmentImageStartsThroughTheEntrypoint(UnitTester $I) : void
    {
        $dockerfile = $this->read('.docker/web/Dockerfile');

        $I->assertStringContainsString('ENTRYPOINT ["dev-entrypoint"]', $dockerfile);
        $I->assertStringContainsString('CMD ["apache2-foreground"]', $dockerfile);
        $I->assertStringContainsString('exec docker-php-entrypoint "$@"', $this->read('.docker/web/dev/dev-entrypoint'));
    }

    public function theMakefileAndTheSchedulerRunAsTheOwner(UnitTester $I) : void
    {
        $I->assertStringContainsString("SHELL := /usr/local/bin/as-dev\n.SHELLFLAGS := /bin/sh -c\n", $this->read('Makefile'));
        $I->assertStringContainsString('command: ["as-dev", "sh", "/var/www/html/bin/scheduler.sh"]', $this->read('docker-compose.yml'));
        // a command of compose that skips the entrypoint of the image would skip the renumbering of www-data
        $I->assertStringNotContainsString('docker-php-entrypoint', $this->read('docker-compose.yml'));
    }

    public function theProductionImageHasNoneOfIt(UnitTester $I) : void
    {
        $dockerfile = $this->read('.docker/web/prod.Dockerfile');

        $I->assertStringNotContainsString('dev-entrypoint', $dockerfile);
        $I->assertStringNotContainsString('as-dev', $dockerfile);
    }

    private function read(string $path) : string
    {
        return FileSystem::read(dirname(__DIR__, 2) . '/' . $path);
    }
}
