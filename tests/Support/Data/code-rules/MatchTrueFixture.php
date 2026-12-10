<?php declare(strict_types=1);

namespace Tests\Support\Data\CodeRules;

class MatchTrueFixture
{
    public function conditions(int $a) : string
    {
        return match (true) { // expect: match.true
            $a > 10 => 'big',
            default => 'small',
        };
    }

    public function oneValueWithConstants(string $status) : int
    {
        return match ($status) {
            'a' => 1,
            'b' => 2,
            default => 0,
        };
    }

    public function matchOnAnExpression(int $a) : string
    {
        return match ($a > 10) {
            false => 'small',
            default => 'big',
        };
    }
}
