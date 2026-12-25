<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Rule\GeoIpRule;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use DateTimeImmutable;
use Tests\Support\UnitTester;

/**
 * GeoIpRule: which addresses are never sent to the provider, how long a cached answer is fresh and what of the answer is believed.
 */
class GeoIpRuleCest
{
    /**
     * @param Example<int, string|bool> $example
     */
    #[DataProvider('addresses')]
    public function onlyPublicAddressLeavesTheApplication(UnitTester $I, Example $example) : void
    {
        $ip = $example[0];
        assert(is_string($ip));

        $I->assertSame($example[1], new GeoIpRule()->isLocal($ip), '"' . $ip . '"');
    }

    public function aCachedAnswerIsFreshForSevenDaysExclusive(UnitTester $I) : void
    {
        $rule = new GeoIpRule();
        $now = new DateTimeImmutable('2030-06-15 12:00:00');

        $I->assertTrue($rule->isFresh(new DateTimeImmutable('2030-06-15 12:00:00'), $now));
        $I->assertTrue($rule->isFresh(new DateTimeImmutable('2030-06-08 12:00:01'), $now));
        $I->assertTrue($rule->isFresh(new DateTimeImmutable('2030-06-08 12:00:00.000001'), $now));
        // exactly seven days old is already stale
        $I->assertFalse($rule->isFresh(new DateTimeImmutable('2030-06-08 12:00:00'), $now));
        $I->assertFalse($rule->isFresh(new DateTimeImmutable('2030-06-08 11:59:59'), $now));
        $I->assertFalse($rule->isFresh(new DateTimeImmutable('2020-01-01 00:00:00'), $now));
    }

    public function aCacheThatWasNeverFilledIsNotFresh(UnitTester $I) : void
    {
        $I->assertFalse(new GeoIpRule()->isFresh(null, new DateTimeImmutable('2030-06-15 12:00:00')));
    }

    public function aSuccessfulAnswerGivesTheCountryAndTheCity(UnitTester $I) : void
    {
        $found = new GeoIpRule()->parse(
            [
                'success' => true,
                'country_code' => 'CZ',
                'city' => 'Praha',
            ],
        );

        $I->assertSame(
            [
                'country' => 'CZ',
                'city' => 'Praha',
            ],
            $found,
        );
    }

    public function theAnswerFitsTheColumns(UnitTester $I) : void
    {
        $rule = new GeoIpRule();
        $lengths = [
            255 => 255,
            256 => 255,
        ];

        foreach ($lengths as $sent => $kept) {
            $found = $rule->parse(
                [
                    'success' => true,
                    'country_code' => 'CZ',
                    'city' => str_repeat('ž', $sent),
                ],
            );
            $I->assertSame(str_repeat('ž', $kept), $found['city'] ?? null);
        }

        $codes = ['', 'C', 'CZE'];

        foreach ($codes as $code) {
            $found = $rule->parse(
                [
                    'success' => true,
                    'country_code' => $code,
                ],
            );
            $I->assertSame(GeoIpRule::UNKNOWN, $found['country'] ?? null, $code);
        }
    }

    public function aMissingOrNonTextualFieldIsUnknown(UnitTester $I) : void
    {
        $rule = new GeoIpRule();

        $I->assertSame(
            [
                'country' => '??',
                'city' => '??',
            ],
            $rule->parse(['success' => true]),
        );
        $I->assertSame(
            [
                'country' => '??',
                'city' => 'Brno',
            ],
            $rule->parse(
                [
                    'success' => true,
                    'country_code' => 42,
                    'city' => 'Brno',
                ],
            ),
        );
        $I->assertSame(
            [
                'country' => 'SK',
                'city' => '??',
            ],
            $rule->parse(
                [
                    'success' => true,
                    'country_code' => 'SK',
                    'city' => null,
                ],
            ),
        );
    }

    /**
     * @param Example<int, mixed> $example
     */
    #[DataProvider('failures')]
    public function anAnswerWithoutRealSuccessIsNotBelieved(UnitTester $I, Example $example) : void
    {
        $I->assertNull(new GeoIpRule()->parse($example[0]));
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    protected function addresses() : array
    {
        return [
            'public v4' => ['8.8.8.8', false],
            'public v6' => ['2606:4700:4700::1111', false],
            'loopback' => ['127.0.0.1', true],
            'private 10/8' => ['10.1.2.3', true],
            'private 172.16/12' => ['172.20.0.5', true],
            'just outside 172.16/12' => ['172.32.0.1', false],
            'private 192.168/16' => ['192.168.1.1', true],
            'reserved 0.0.0.0' => ['0.0.0.0', true],
            'reserved 240/4' => ['240.0.0.1', true],
            'v6 loopback' => ['::1', true],
            'v6 unique local' => ['fd00::1', true],
            'link-local (the cloud metadata address)' => ['169.254.169.254', true],
            'carrier grade NAT 100.64/10' => ['100.64.0.1', true],
            'documentation range TEST-NET-2' => ['198.51.100.77', true],
            'multicast' => ['224.0.0.1', true],
            'v6 link-local' => ['fe80::1', true],
            'v4 loopback written as v6' => ['::ffff:127.0.0.1', true],
            'v4 private written as v6' => ['::ffff:10.0.0.1', true],
            'not an address' => ['example.com', true],
            'empty' => ['', true],
            'with a quote' => ["8.8.8.8'", true],
        ];
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    protected function failures() : array
    {
        return [
            'success false' => [
                [
                    'success' => false,
                    'country_code' => 'CZ',
                ]],
            'success as a text' => [
                [
                    'success' => 'true',
                    'country_code' => 'CZ',
                ]],
            'success as one' => [
                [
                    'success' => 1,
                    'country_code' => 'CZ',
                ]],
            'no success' => [['country_code' => 'CZ']],
            'an empty list' => [[]],
            'a text' => ['success'],
            'null' => [null],
            'a number' => [7],
        ];
    }
}
