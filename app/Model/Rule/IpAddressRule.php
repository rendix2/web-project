<?php declare(strict_types=1);

namespace App\Model\Rule;

use Nette\Http\IPAddress;

/**
 * Whether a text is an IP address (v4 or v6): what a counter of attempts per address accepts before it counts or stores anything.
 */
class IpAddressRule
{
    public function isValid(string $address) : bool
    {
        return IPAddress::isValid($address);
    }
}
