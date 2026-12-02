<?php declare(strict_types=1);

namespace Tests\Unit;

use Tests\Support\UnitTester;

/**
 * No inheritance of our own classes (AGENTS.md "Composition, not inheritance"): no `abstract class` in `app/` and no class that
 * extends another class of `App\`. Inheritance leads to a constructor hell (every child repeats the dependencies of its parent) and
 * to the parent's `protected` members that a child uses behind the back of the constructor. What a base class did is a service
 * (constructor-injected), an event listener (`config/services.neon` decorators), an attribute (`#[RequiresPermission]`) or a decorator
 * (`LocaleRouter`). Extending a class of a library (Presenter, Datagrid, Doctrine Type, ...) is fine, the library asks for it.
 */
class NoInheritanceOfOwnClassesCest
{
    public function noAbstractClassAndNoParentFromTheApplication(UnitTester $I) : void
    {
        $directory = dirname(__DIR__, 2) . '/app';
        $found = [];

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }

            $content = (string) file_get_contents($file->getPathname());
            $relative = substr($file->getPathname(), strlen($directory) + 1);

            if (preg_match('~^\s*abstract\s+class\s~m', $content) === 1) {
                $found[] = $relative . ': an abstract class';
            }

            if (preg_match('~^\s*(?:final\s+)?class\s+\w+\s+extends\s+(\\\\?App\\\\\w[\w\\\\]*)~m', $content, $match) === 1) {
                $found[] = $relative . ': extends ' . $match[1];
            }

            // a class that extends a class of the own namespace imported by `use App\...` under its short name
            if (preg_match('~^\s*(?:final\s+)?class\s+\w+\s+extends\s+(\w+)~m', $content, $match) === 1
                && preg_match('~^use\s+App\\\\[\w\\\\]*\\\\' . $match[1] . ';~m', $content) === 1) {
                $found[] = $relative . ': extends ' . $match[1] . ' of App\\';
            }
        }

        $I->assertSame([], $found, "Composition, not inheritance:\n" . implode("\n", $found));
    }
}
