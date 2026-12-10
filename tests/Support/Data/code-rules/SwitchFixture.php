<?php declare(strict_types=1);

namespace Tests\Support\Data\CodeRules;

class SwitchFixture
{
    public function switched(string $status) : int
    {
        return match ($status) {
            'a' => 1,
            default => 0,
        };
    }

    public function matched(string $status) : int
    {
        return match ($status) {
            'a' => 1,
            default => 0,
        };
    }
}
