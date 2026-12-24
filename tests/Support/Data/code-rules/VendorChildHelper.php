<?php declare(strict_types=1);

namespace Tests\Support\Data\CodeRules;

use Nette\Utils\Strings;

/**
 * An own class that extends a vendor one: it inherits the static API of the vendor and has a static method of its own.
 */
class VendorChildHelper extends Strings
{
    public static function own() : int
    {
        return 1;
    }
}
