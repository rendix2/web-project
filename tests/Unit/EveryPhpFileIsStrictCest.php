<?php declare(strict_types=1);

namespace Tests\Unit;

use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use Nette\Utils\Strings;
use Tests\Support\UnitTester;

/**
 * Every PHP file has `declare(strict_types=1)` as its first statement (decided by the user 2026-12-22, all projects): the `*.php` files, the
 * `*.phtml` templates and the scripts without an extension that start with `<?php` (`bin/console`, `latte-lint`). A script with a
 * shebang line may carry it right after `<?php`. `ruleset.xml` guards the exact form of `*.php` files, this test also the rest.
 */
class EveryPhpFileIsStrictCest
{
    private const string FIRST_STATEMENT = '~^(?:#![^\n]*\n)?<\?php\s+declare\(strict_types=1\);~';

    public function everyPhpFileDeclaresStrictTypes(UnitTester $I) : void
    {
        $root = dirname(__DIR__, 2);
        $violations = [];
        $scanned = 0;

        $directories = ['app', 'bin', 'config', 'tests', 'www'];

        foreach ($directories as $directory) {
            if (!is_dir($root . '/' . $directory)) {
                continue;
            }

            foreach (Finder::findFiles('*')->exclude('_generated', '_output', 'node_modules', 'assets', 'dist')->from($root . '/' . $directory) as $file) {
                $content = FileSystem::read($file->getPathname());

                if (!$this->isPhp($file->getExtension(), $content)) {
                    continue;
                }

                $scanned++;

                if (Strings::match($content, self::FIRST_STATEMENT) === null) {
                    $violations[] = Strings::after($file->getPathname(), $root . '/') ?? $file->getPathname();
                }
            }
        }

        foreach (Finder::findFiles('*')->in($root) as $file) {
            $content = FileSystem::read($file->getPathname());

            if (!$this->isPhp($file->getExtension(), $content)) {
                continue;
            }

            $scanned++;

            if (Strings::match($content, self::FIRST_STATEMENT) === null) {
                $violations[] = $file->getFilename();
            }
        }

        $I->assertGreaterThan(100, $scanned, 'The scan did not find the PHP files.');
        $I->assertSame([], $violations, "These files do not start with declare(strict_types=1):\n" . implode("\n", $violations));
    }

    private function isPhp(string $extension, string $content) : bool
    {
        if ($extension === 'php' || $extension === 'phtml') {
            return true;
        }

        return $extension === '' && Strings::match($content, '~^(?:#![^\n]*\n)?<\?php~') !== null;
    }
}
