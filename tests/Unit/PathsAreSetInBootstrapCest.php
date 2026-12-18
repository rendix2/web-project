<?php declare(strict_types=1);

namespace Tests\Unit;

use Tests\Support\UnitTester;

/**
 * Paths are set only in App\Bootstrap (AGENTS.md "Paths"): a config names a parameter as a whole (`%mailDir%`), it does not
 * compose a path from one or write an absolute one; a class gets a directory from the container.
 */
class PathsAreSetInBootstrapCest
{
    public function noConfigAndNoClassComposesPath(UnitTester $I) : void
    {
        $root = dirname(__DIR__, 2);
        $found = [];

        $directories = ['config', 'app'];

        foreach ($directories as $directory) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if (!$file instanceof \SplFileInfo || !in_array($file->getExtension(), ['neon', 'php'], true) || $file->getFilename() === 'Bootstrap.php') {
                    continue;
                }

                $pattern = $file->getExtension() === 'neon'
                    // a parameter followed by a path, or an absolute path of the container
                    ? '~%\w*Dir%/|/var/www~'
                    // a path that climbs out of the directory of the class
                    : "~__DIR__\s*\.\s*'/\.\.(?!/\.\./vendor/autoload)|/var/www~";

                if (preg_match($pattern, (string) file_get_contents($file->getPathname())) === 1) {
                    $found[] = substr($file->getPathname(), strlen($root) + 1);
                }
            }
        }

        $I->assertSame([], $found, "Set the path in App\\Bootstrap::parameters():\n" . implode("\n", $found));
    }
}
