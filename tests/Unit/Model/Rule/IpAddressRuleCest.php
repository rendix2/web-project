<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Rule\IpAddressRule;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Tests\Support\UnitTester;

/**
 * IpAddressRule: what counts as an IP address (v4 and v6) and what never reaches a counter or a query.
 */
class IpAddressRuleCest
{
    /**
     * @param Example<int, string|bool> $example
     */
    #[DataProvider('addresses')]
    public function itKnowsAnAddress(UnitTester $I, Example $example) : void
    {
        $text = $example[0];
        assert(is_string($text));

        $I->assertSame($example[1], new IpAddressRule()->isValid($text), '"' . $text . '"');
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    protected function addresses() : array
    {
        return [
            'v4' => ['192.168.1.20', true],
            'loopback' => ['127.0.0.1', true],
            'v4 zeros' => ['0.0.0.0', true],
            'v6' => ['2001:db8::1', true],
            'v6 loopback' => ['::1', true],
            'v6 mapped v4' => ['::ffff:192.0.2.1', true],
            'octet over 255' => ['256.1.1.1', false],
            'too few octets' => ['1.2.3', false],
            'a leading zero' => ['01.2.3.4', false],
            'a host name' => ['example.com', false],
            'with a port' => ['1.2.3.4:80', false],
            'with a space' => [' 1.2.3.4', false],
            'a quote' => ["1.2.3.4'", false],
            'a network' => ['10.0.0.0/8', false],
            'empty' => ['', false],
            'text' => ['not an address', false],
        ];
    }
}
