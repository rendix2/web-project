<?php declare(strict_types=1);

namespace Tests\Unit;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\Support\UnitTester;

/**
 * Every text exists in every language: each translation file has the same keys in cs, en and sk, and each localised mail
 * template exists in all three.
 */
class TranslationsAreCompleteCest
{
    private const array LOCALES = ['cs', 'en', 'sk'];

    public function everyTranslationKeyExistsInEveryLanguage(UnitTester $I) : void
    {
        $problems = [];
        $domains = $this->localised('json');

        $I->assertNotSame([], $domains);

        foreach ($domains as $domain) {
            $keys = [];

            foreach (self::LOCALES as $locale) {
                $path = $domain . '.' . $locale . '.json';
                $content = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

                if (!is_array($content)) {
                    $problems[] = $path . ': missing or not valid JSON';

                    continue;
                }

                $keys[$locale] = $this->keys($content);
            }

            $all = array_unique(array_merge([], ...array_values($keys)));

            foreach ($keys as $locale => $present) {
                foreach (array_diff($all, $present) as $missing) {
                    $problems[] = $domain . '.' . $locale . '.json: missing key ' . $missing;
                }
            }
        }

        $I->assertSame([], $problems, implode("\n", $problems));
    }

    public function everyLocalisedTemplateExistsInEveryLanguage(UnitTester $I) : void
    {
        $problems = [];
        $templates = $this->localised('latte');

        $I->assertNotSame([], $templates);

        foreach ($templates as $template) {
            foreach (self::LOCALES as $locale) {
                if (!is_file($template . '.' . $locale . '.latte')) {
                    $problems[] = $template . '.' . $locale . '.latte is missing';
                }
            }
        }

        $I->assertSame([], $problems, implode("\n", $problems));
    }

    // Regression (2026-12-08): the button of the role edit page showed its key - the key was missing in ALL languages
    public function everyKeyWrittenInTheCodeIsTranslated(UnitTester $I) : void
    {
        $translated = [];

        foreach ($this->localised('json') as $domain) {
            $content = json_decode((string) file_get_contents($domain . '.cs.json'), true);
            $I->assertIsArray($content);

            foreach ($this->keys($content) as $key) {
                $translated[basename($domain) . '.' . $key] = true;
            }
        }

        $problems = [];
        $used = 0;
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/app', RecursiveDirectoryIterator::SKIP_DOTS));

        foreach ($files as $file) {
            assert($file instanceof SplFileInfo);

            if (!in_array($file->getExtension(), ['php', 'latte'], true)) {
                continue;
            }

            // a literal key of a page or of the shared messages; a key ending with a dot is finished at run time
            preg_match_all(
                '~(?:[\'"]|\{_)((?:(?:admin|web)-[A-Za-z]+(?:-[A-Za-z]+)*|messages)\.[A-Za-z0-9_.]*[A-Za-z0-9_])(?=[\'"}|,])~',
                (string) file_get_contents($file->getPathname()),
                $matches
            );

            foreach ($matches[1] as $key) {
                $used++;

                if (!isset($translated[$key])) {
                    $problems[] = $file->getFilename() . ': ' . $key;
                }
            }
        }

        $I->assertGreaterThan(100, $used);
        $I->assertSame([], $problems, implode("\n", $problems));
    }

    // Regression (2026-12-07): typos and an English word in the Czech texts
    public function czechTextsHaveNoKnownTypos(UnitTester $I) : void
    {
        $problems = [];

        foreach ($this->localised('json') as $domain) {
            $content = (string) file_get_contents($domain . '.cs.json');

            $typos = ['Přechozí', '"Cancel"', 'andresu', ' is povinn', 'obsahovat číslicí'];

            foreach ($typos as $typo) {
                if (str_contains($content, $typo)) {
                    $problems[] = $domain . '.cs.json: ' . $typo;
                }
            }
        }

        $I->assertSame([], $problems, implode("\n", $problems));
    }

    /**
     * Nested objects of a file are the parts of a dotted key.
     *
     * @param array<mixed> $content
     * @return list<string>
     */
    private function keys(array $content, string $prefix = '') : array
    {
        $keys = [];

        foreach ($content as $key => $value) {
            if (is_array($value)) {
                $keys = [...$keys, ...$this->keys($value, $prefix . $key . '.')];
            } else {
                $keys[] = $prefix . $key;
            }
        }

        return $keys;
    }

    /**
     * @return list<string> paths without the `.<locale>.<extension>` end
     */
    private function localised(string $extension) : array
    {
        $found = [];
        $pattern = '~\.(' . implode('|', self::LOCALES) . ')\.' . $extension . '$~';
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/app', RecursiveDirectoryIterator::SKIP_DOTS));

        foreach ($files as $file) {
            assert($file instanceof SplFileInfo);

            $base = preg_replace($pattern, '', $file->getPathname(), -1, $count);

            if ($count === 1 && $base !== null) {
                $found[$base] = $base;
            }
        }

        return array_values($found);
    }
}
