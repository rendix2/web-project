<?php declare(strict_types=1);

namespace Tests\Unit;

use App\Bootstrap;
use Tests\Support\UnitTester;

/**
 * The test database is chosen by APP_TEST_DB=1 of the environment only (never by the Host header: a visitor could send it), never inside
 * the production image; the Functional, Acceptance and E2E suites ask the service web-project-web-test, not the web server of the development.
 */
class TestDatabaseDetectionCest
{
    private string|false $previous;

    public function _before() : void
    {
        $this->previous = getenv('APP_TEST_DB');
    }

    public function _after() : void
    {
        putenv($this->previous === false ? 'APP_TEST_DB' : 'APP_TEST_DB=' . $this->previous);
    }

    public function theVariableSwitchesToTheTestDatabase(UnitTester $I) : void
    {
        putenv('APP_TEST_DB=1');

        $I->assertTrue(new Bootstrap(__DIR__ . '/no-such-marker')->isTestDatabase());
    }

    public function withoutItTheDevDatabaseIsUsed(UnitTester $I) : void
    {
        putenv('APP_TEST_DB');

        $I->assertFalse(new Bootstrap(__DIR__ . '/no-such-marker')->isTestDatabase());
    }

    public function productionNeverUsesIt(UnitTester $I) : void
    {
        putenv('APP_TEST_DB=1');

        $I->assertFalse(new Bootstrap(__FILE__)->isTestDatabase());
    }

    public function theHostHeaderDecidesNothing(UnitTester $I) : void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/app/Bootstrap.php');

        $I->assertStringNotContainsString('HTTP_HOST', $source, 'A visitor sends the Host header: it must not choose the database.');
        $I->assertStringNotContainsString('REQUEST_URI', $source, 'A visitor sends the request URI: it must not choose the configuration.');
    }

    public function noSuiteAsksTheWebServerOfTheDevelopment(UnitTester $I) : void
    {
        $suites = ['Functional', 'Acceptance', 'E2E'];

        foreach ($suites as $suite) {
            $yml = (string) file_get_contents(dirname(__DIR__) . '/' . $suite . '.suite.yml');

            $I->assertStringNotContainsString("url: http://web-project-web\n", $yml, $suite);
            $I->assertStringContainsString('url: http://web-project-web-test', $yml, $suite);
        }
    }
}
