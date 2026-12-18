<?php declare(strict_types=1);

namespace Tests\Unit;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\Support\UnitTester;

/**
 * "Now" comes from the injected `Psr\Clock\ClockInterface` (`App\Service\SystemClock`), never from `new DateTimeImmutable()`, `time()` or
 * `date()`: a service that reads the clock itself cannot be tested at another time. Exempt are the places that cannot ask for a service:
 * the entities (a data object sets its own `createdAt`; a test that needs another time assigns it), the fixtures, the migrations and the
 * clock itself. Move the rest to the clock when you touch it.
 */
class NoDirectClockReadCest
{
    private const string PATTERN = '~new\s+\\\\?DateTime(?:Immutable)?\s*\(|(?<![\w>:$])(?:time|date|gmdate|strtotime|microtime|hrtime|date_create)\s*\(~';

    /** a path (relative to app/) that is allowed to read the clock */
    private const array EXEMPT = ['Model/Entity/', 'Database/Fixtures/', 'Database/Migrations/', 'Service/SystemClock.php'];

    public function theServicesAskTheClockForTheTime(UnitTester $I) : void
    {
        $directory = dirname(__DIR__, 2) . '/app';
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
        $exempt = self::EXEMPT;
        $violations = [];

        foreach ($files as $file) {
            assert($file instanceof SplFileInfo);

            $relative = substr($file->getPathname(), strlen($directory) + 1);

            if ($file->getExtension() !== 'php' || $this->isExempt($relative, $exempt)) {
                continue;
            }

            $lines = file($file->getPathname());
            $lines = $lines === false ? [] : $lines;

            foreach ($lines as $number => $line) {
                // a comment may say "up to date (new classes)"
                $code = ltrim($line);
                $isComment = str_starts_with($code, '//') || str_starts_with($code, '*') || str_starts_with($code, '/*');

                if (!$isComment && preg_match(self::PATTERN, $line) === 1) {
                    $violations[] = $relative . ':' . ($number + 1);
                }
            }
        }

        $I->assertSame([], $violations, 'Ask Psr\Clock\ClockInterface for the time (->now(), ->modify()), do not read the clock directly.');
    }

    public function theGuardRecognisesTheDirectReads(UnitTester $I) : void
    {
        $reads = [
            '$a = new DateTimeImmutable();',
            '$a = new \DateTimeImmutable(\'-7 days\');',
            '$a = new DateTime ();',
            '$a = time();',
            '$a = date(\'Y\');',
            '$a = strtotime(\'+1 day\');',
            '$a = microtime(true);',
            'return date_create();',
        ];
        $allowed = [
            '$a = $this->clock->now();',
            '$a = $this->clock->now()->modify(\'-7 days\');',
            '$a = DateTimeImmutable::createFromInterface($time);',
            '$a = $user->createdAt;',
            '$a = $this->datetime(1);',
            '$lifetime(1);',
        ];

        foreach ($reads as $line) {
            $I->assertSame(1, preg_match(self::PATTERN, $line), $line);
        }

        foreach ($allowed as $line) {
            $I->assertSame(0, preg_match(self::PATTERN, $line), $line);
        }
    }

    /**
     * @param list<string> $exempt
     */
    private function isExempt(string $relative, array $exempt) : bool
    {
        foreach ($exempt as $prefix) {
            if (str_starts_with($relative, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
