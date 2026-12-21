<?php declare(strict_types=1);

namespace Tests\Unit;

use Nette\Utils\FileSystem;
use Tests\Support\UnitTester;

/**
 * Apache of every image serves www/, not the project: with the project as the web root only the rewrites of a .htaccess hide
 * the sources, the configuration and vendor (`/vendor/autoload.php/sys/` got around them). The production image is not
 * reached by any HTTP test, so the Dockerfiles are read.
 *
 * @package Tests\Unit
 */
class DocumentRootIsWwwCest
{
    public function everyImageServesOnlyWww(UnitTester $I) : void
    {
        $dockerfiles = ['.docker/web/Dockerfile', '.docker/web/prod.Dockerfile'];

        foreach ($dockerfiles as $dockerfile) {
            $I->assertStringContainsString(
                'DocumentRoot /var/www/html/www|',
                FileSystem::read(dirname(__DIR__, 2) . '/' . $dockerfile),
                $dockerfile . ' does not move the document root to www/.',
            );
        }
    }
}
