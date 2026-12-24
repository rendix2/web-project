<?php declare(strict_types=1);

namespace Tests\Unit;

use Nette\Utils\FileSystem;
use Nette\Utils\Strings;
use Tests\Support\UnitTester;

/**
 * What git ignores does not go into the production image either: `COPY . .` of .docker/web/prod.Dockerfile takes everything that
 * .dockerignore does not name, a local config or an environment file of a developer included.
 */
class NothingLocalGoesIntoTheImageCest
{
    /**
     * Ignored by git and needed by the build: CI writes the production config before it, a project made from the template commits
     * the lock files.
     */
    private const array NEEDED = ['config/env/prod.neon', 'composer.lock', 'package-lock.json'];

    public function everyPathGitIgnoresIsIgnoredByDockerToo(UnitTester $I) : void
    {
        $docker = $this->patterns('.dockerignore');
        $needed = self::NEEDED;
        $missing = [];

        foreach ($this->patterns('.gitignore') as $path) {
            $covered = array_any($docker, fn (string $pattern) : bool => $path === $pattern || str_starts_with($path, $pattern . '/'));

            if (!$covered && !in_array($path, $needed, true)) {
                $missing[] = $path;
            }
        }

        $I->assertSame([], $missing);
    }

    public function theEnvironmentFilesAndTheLocalConfigAreNotCopied(UnitTester $I) : void
    {
        $docker = $this->patterns('.dockerignore');
        $local = ['config/local.neon', '**/.env', '**/.env.*', '.claude'];

        foreach ($local as $path) {
            $I->assertContains($path, $docker);
        }
    }

    /**
     * @return list<string>
     */
    private function patterns(string $file) : array
    {
        $patterns = [];

        foreach (Strings::split(FileSystem::read(dirname(__DIR__, 2) . '/' . $file), '~\R~') as $line) {
            $line = Strings::trim($line);

            if ($line !== '' && !str_starts_with($line, '#')) {
                $patterns[] = $line;
            }
        }

        return $patterns;
    }
}
