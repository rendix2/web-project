<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Rule\DeviceRule;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Tests\Support\UnitTester;

/**
 * DeviceRule: the device is "this one" only for the same id; a session without a record (`null`) is no device.
 */
class DeviceRuleCest
{
    /**
     * @param Example<int, int|bool|null> $example
     */
    #[DataProvider('pairs')]
    public function onlyTheSameIdIsThisDevice(UnitTester $I, Example $example) : void
    {
        $deviceId = $example[0];
        $current = $example[1];
        assert(is_int($deviceId) && ($current === null || is_int($current)));

        $I->assertSame($example[2], new DeviceRule()->isThisDevice($deviceId, $current), $deviceId . ' / ' . ($current ?? 'null'));
    }

    /**
     * @return array<string, array{0: int, 1: int|null, 2: bool}>
     */
    protected function pairs() : array
    {
        return [
            'the same' => [5, 5, true],
            'another' => [1, 2, false],
            'another, the other way' => [2, 1, false],
            'a session without a record' => [5, null, false],
            'zero is not null' => [0, null, false],
            'zero is zero' => [0, 0, true],
        ];
    }
}
