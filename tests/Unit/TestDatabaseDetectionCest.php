<?php declare(strict_types=1);

namespace Tests\Unit;

use App\Bootstrap;
use Tests\Support\UnitTester;

/**
 * The test database is chosen by WP_TEST_DB=1 or by the host name of the browser tests, never inside the production image.
 */
class TestDatabaseDetectionCest
{
    private string|false $previous;

    public function _before() : void
    {
        $this->previous = getenv('WP_TEST_DB');
    }

    public function _after() : void
    {
        putenv($this->previous === false ? 'WP_TEST_DB' : 'WP_TEST_DB=' . $this->previous);
    }

    public function theVariableSwitchesToTheTestDatabase(UnitTester $I) : void
    {
        putenv('WP_TEST_DB=1');

        $I->assertTrue(new Bootstrap(__DIR__ . '/no-such-marker')->isTestDatabase());
    }

    public function withoutItTheDevDatabaseIsUsed(UnitTester $I) : void
    {
        putenv('WP_TEST_DB');

        $I->assertFalse(new Bootstrap(__DIR__ . '/no-such-marker')->isTestDatabase());
    }

    public function productionNeverUsesIt(UnitTester $I) : void
    {
        putenv('WP_TEST_DB=1');

        $I->assertFalse(new Bootstrap(__FILE__)->isTestDatabase());
    }
}
