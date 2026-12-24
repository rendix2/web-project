<?php declare(strict_types=1);

namespace Tests\Support\Data\CodeRules;

use Nette\Utils\Strings;

class StaticCallFixture extends OwnHelper
{
    public function ownStaticCall() : int
    {
        return OwnHelper::help(); // expect: staticCall.own
    }

    public function legacyHelperIsAllowed() : int
    {
        return LegacyHelper::convert(1);
    }

    public function selfAndStaticAreFine() : int
    {
        return self::help() + static::help();
    }

    public function constantsAndEnumsAreFine() : string
    {
        $status = OwnStatus::from('open');

        return $status->value . OwnStatus::Closed->value . count(OwnStatus::cases()) . OwnHelper::Limit;
    }

    public function vendorStaticApiIsFine() : string
    {
        return Strings::lower('A');
    }

    public function inheritedVendorStaticApiIsFine() : string
    {
        return VendorChildHelper::lower('A');
    }

    public function ownStaticCallOnVendorChild() : int
    {
        return VendorChildHelper::own(); // expect: staticCall.own
    }

    public function newIsFine() : int
    {
        return new OwnHelper()->instance();
    }
}
