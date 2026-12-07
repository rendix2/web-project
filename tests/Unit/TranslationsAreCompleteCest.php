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

                $keys[$locale] = array_keys($content);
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

    // Regression (2026-12-07): typos and an English word in the Czech texts
    public function czechTextsHaveNoKnownTypos(UnitTester $I) : void
    {
        $problems = [];

        foreach ($this->localised('json') as $domain) {
            $content = (string) file_get_contents($domain . '.cs.json');

            foreach (['Přechozí', '"Cancel"', 'andresu', ' is povinn', 'obsahovat číslicí'] as $typo) {
                if (str_contains($content, $typo)) {
                    $problems[] = $domain . '.cs.json: ' . $typo;
                }
            }
        }

        $I->assertSame([], $problems, implode("\n", $problems));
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
