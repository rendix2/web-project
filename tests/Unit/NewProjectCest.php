<?php declare(strict_types=1);

namespace Tests\Unit;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\Support\UnitTester;

/**
 * What a project made by `composer create-project` gets. Regression (2026-12-08): the archive left out the tests, the CI and
 * .gitignore, and the lock files would have stayed ignored there.
 */
class NewProjectCest
{
    public function theArchiveKeepsEverythingButTheNotesOfTheTemplate(UnitTester $I) : void
    {
        preg_match_all('~^(\S+)\s+export-ignore~m', $this->read('.gitattributes'), $matches);

        $I->assertSame(['.claude'], $matches[1]);
    }

    public function theNewProjectCommitsItsLockFiles(UnitTester $I) : void
    {
        $directory = sys_get_temp_dir() . '/new-project-' . bin2hex(random_bytes(6));
        mkdir($directory);
        file_put_contents($directory . '/.gitignore', $this->read('.gitignore'));

        $process = proc_open([PHP_BINARY, dirname(__DIR__, 2) . '/bin/post-create-project.php', $directory], [1 => ['pipe', 'w']], $pipes);
        $I->assertIsResource($process);
        stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $I->assertSame(0, proc_close($process));

        $ignored = preg_split('~\R~', (string) file_get_contents($directory . '/.gitignore'));
        unlink($directory . '/.gitignore');
        rmdir($directory);

        $I->assertNotContains('composer.lock', $ignored);
        $I->assertNotContains('package-lock.json', $ignored);
        $I->assertContains('vendor', $ignored);
        $I->assertContains('config/env/prod.neon', $ignored);
        $I->assertStringContainsString('@php bin/post-create-project.php', $this->read('composer.json'));
    }

    public function theProductionImageBuildsWithAndWithoutLockFiles(UnitTester $I) : void
    {
        $dockerfile = $this->read('.docker/web/prod.Dockerfile');

        $I->assertStringContainsString('composer.lock* ./', $dockerfile);
        $I->assertStringContainsString('package-lock.json* ./', $dockerfile);
        $I->assertStringContainsString('if [ -f package-lock.json ]; then npm ci; else npm install; fi', $dockerfile);
    }

    // Regression (2026-12-08): every page of the production image was a 500, the search of services loaded a class that implements
    // an interface of PHPStan, a development dependency
    public function theProductionImageNeedsNoDevelopmentPackage(UnitTester $I) : void
    {
        $I->assertMatchesRegularExpression('~exclude:\\s+(?:#.*\\s+)*files:\\s+- PHPStan\\b~', $this->read('config/services.neon'));

        $app = dirname(__DIR__, 2) . '/app';
        $problems = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($app, FilesystemIterator::SKIP_DOTS)) as $file) {
            assert($file instanceof SplFileInfo);
            $path = $file->getPathname();

            if ($file->getExtension() !== 'php' || str_starts_with($path, $app . '/PHPStan/')) {
                continue;
            }

            if (preg_match('~^use (PHPStan|PhpParser|Codeception|PHPUnit|Rector|Tester)\\\\~m', (string) file_get_contents($path)) === 1) {
                $problems[] = $path;
            }
        }

        $I->assertSame([], $problems);
    }

    private function read(string $file) : string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $file);
    }
}
