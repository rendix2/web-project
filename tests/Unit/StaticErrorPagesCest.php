<?php declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Tests\Support\UnitTester;

/**
 * 500 and 503 are shown when the application cannot work: plain files that need nothing and run no script (the CSP forbids it).
 */
class StaticErrorPagesCest
{
    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('pages')]
    public function thePageStandsAlone(UnitTester $I, Example $example) : void
    {
        $name = $example[0];
        $title = $example[1];
        assert(is_string($name) && is_string($title));

        $file = dirname(__DIR__, 2) . '/app/UI/Error/Error5xx/' . $name;
        $source = (string) file_get_contents($file);

        ob_start();
        require $file;
        $page = ob_get_clean();

        $I->assertStringContainsString('<h1>' . $title . '</h1>', $page);
        $I->assertStringContainsString('<html lang="cs">', $page);
        $I->assertStringNotContainsString('<script', $page);
        $I->assertStringNotContainsString('use App', $source);
        $I->assertStringNotContainsString('{asset', $source);
    }

    /**
     * @return list<array{string, string}>
     */
    protected function pages() : array
    {
        return [['500.phtml', 'Něco se pokazilo'], ['503.phtml', 'Probíhá údržba']];
    }
}
