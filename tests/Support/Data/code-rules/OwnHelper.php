<?php declare(strict_types=1);

namespace Tests\Support\Data\CodeRules;

class OwnHelper
{
    public const int Limit = 5;

    public static function help() : int
    {
        return self::Limit;
    }

    public function instance() : int
    {
        return self::help();
    }
}
