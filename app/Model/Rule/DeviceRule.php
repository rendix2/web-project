<?php declare(strict_types=1);

namespace App\Model\Rule;

/**
 * Which device of a user is "this one": the "stay logged in" record the running session belongs to. A session without such a record has
 * no id (`null`) and is no device of the list, so `null` is never "this device".
 */
class DeviceRule
{
    /**
     * Strict on purpose: `0 == null` is true in PHP, a loose comparison would make the device with id 0 "this one" for a session
     * without a record.
     */
    public function isThisDevice(int $deviceId, ?int $currentDeviceId) : bool
    {
        return $deviceId === $currentDeviceId;
    }
}
