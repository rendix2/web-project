<?php declare(strict_types=1);

namespace Tests\Unit;

use Tests\Support\UnitTester;

/**
 * The Unit suite runs without the DI container, the database and the network (tests/Unit.suite.yml enables only Asserts and
 * `make unit` does not prepare the database). This guard keeps a Unit test from reaching them on its own: a test that needs a
 * service, the database or HTTP belongs to the Integration suite. A recording fake (tests/Support/Unit) is fine.
 * (The same test lives in alfred, family-tree and bb.)
 *
 * What is allowed is an EXCEPTION from a ban (decided by the user 2026-12-23, agreed by all projects): everything of `Doctrine\DBAL\` and
 * `GuzzleHttp\` is forbidden except the pure classes (platforms, types, exceptions; Psr7, middleware, the handler stack, MockHandler), so a
 * new class is forbidden by itself. A Guzzle client is allowed only with a `handler` (the fake), a bare `new Client()` and
 * `HandlerStack::create()` without a handler send real requests.
 */
class UnitTestsStayIsolatedCest
{
    private const array FORBIDDEN = [
        '~->grabService\s*\(~' => 'the DI container (grabService)',
        '~\bNette\\\\(?:DI\\\\Container|Bootstrap\\\\Configurator)\b~' => 'the DI container',
        // the pure classes of DBAL (a platform object, a type, an exception) touch no database; a connection or a driver does
        '~\bDoctrine\\\\DBAL\\\\(?!(?:Platforms|Types|Exception)\b)~' => 'the database (DBAL)',
        '~\bDoctrine\\\\ORM\\\\(?:EntityManager\b(?!Interface)|ORMSetup)~' => 'the database (a real EntityManager)',
        '~\bApp\\\\Database\\\\EntityManagerDecorator\b~' => 'the database (EntityManagerDecorator)',
        '~\bnew\s+\\\\?PDO\b|\bpg_connect\s*\(~' => 'the database (PDO / pg)',
        '~\bGuzzleHttp\\\\(?!(?:Psr7|Exception|Middleware|HandlerStack|Handler\\\\MockHandler|Client)\b)~' => 'the network (a real Guzzle handler)',
        '~\bnew\s+(?:\\\\?GuzzleHttp\\\\)?Client\s*\((?![^;]*[\'"]handler[\'"])~' => 'the network (a Guzzle client without a handler)',
        '~\bHandlerStack::create\s*\(\s*\)~' => 'the network (HandlerStack::create() without a handler)',
        '~\bcurl_init\s*\(|\bfsockopen\s*\(~' => 'the network',
        '~\bTests\\\\Support\\\\Helper\\\\~' => 'a helper of the database',
    ];

    public function unitTestsReachNoContainerDatabaseOrNetwork(UnitTester $I) : void
    {
        $directory = dirname(__DIR__) . '/Unit';
        $found = [];
        $scanned = 0;

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php' || $file->getPathname() === __FILE__) {
                continue;
            }

            $scanned++;
            $content = (string) file_get_contents($file->getPathname());

            foreach ($this->violations($content) as $line => $reaches) {
                $found[] = substr($file->getPathname(), strlen($directory) + 1) . ':' . $line . ' reaches ' . $reaches;
            }
        }

        $I->assertGreaterThan(10, $scanned, 'The scan did not find the Unit tests.');
        $I->assertSame([], $found, "Move these tests to tests/Integration:\n" . implode("\n", $found));
    }

    /**
     * The guard itself: what it must catch and what it must let through (a regex that stopped matching would let everything in).
     */
    public function theGuardCatchesTheRealThingsAndLetsThePureClassesThrough(UnitTester $I) : void
    {
        $forbidden = [
            'use Doctrine\\DBAL\\Connection;',
            'use Doctrine\\DBAL\\DriverManager;',
            'use Doctrine\\DBAL\\Driver\\PDO\\PgSQL\\Driver;',
            'use Doctrine\\ORM\\EntityManager;',
            'new \\GuzzleHttp\\Client();',
            'use GuzzleHttp\\Client; $client = new Client();',
            'use GuzzleHttp\\Handler\\MockHandler; HandlerStack::create();',
            'use GuzzleHttp\\Handler\\CurlHandler;',
            'use GuzzleHttp\\Handler\\StreamHandler;',
            'curl_init();',
        ];

        foreach ($forbidden as $source) {
            $I->assertNotSame([], $this->violations($source), 'Must be forbidden: ' . $source);
        }

        $allowed = [
            'use Doctrine\\DBAL\\Platforms\\PostgreSQLPlatform;',
            'use Doctrine\\DBAL\\Types\\ConversionException;',
            'use Doctrine\\DBAL\\Exception;',
            'use GuzzleHttp\\Psr7\\Response;',
            'use GuzzleHttp\\Handler\\MockHandler;',
            'new Client([\'handler\' => HandlerStack::create(new MockHandler())]);',
        ];

        foreach ($allowed as $source) {
            $I->assertSame([], $this->violations($source), 'Must be allowed: ' . $source);
        }
    }

    /**
     * @return array<int, string> what the source reaches, by the line
     */
    private function violations(string $content) : array
    {
        $found = [];

        foreach (self::FORBIDDEN as $pattern => $reaches) {
            if (preg_match($pattern, $content, $match, PREG_OFFSET_CAPTURE) === 1) {
                $line = substr_count(substr($content, 0, $match[0][1]), "\n") + 1;
                $found[$line] = $reaches;
            }
        }

        return $found;
    }
}
