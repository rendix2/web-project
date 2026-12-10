<?php declare(strict_types=1);

namespace Tests\Support\Data\CodeRules;

class NestedTernaryFixture
{
    public function flat(int $a) : string
    {
        return $a > 0 ? 'positive' : 'other';
    }

    public function nestedInElse(int $a, int $b) : string
    {
        return $a > 0 ? 'a' : ($b > 0 ? 'b' : 'c'); // expect: ternary.nested
    }

    public function nestedInIf(int $a, int $b) : string
    {
        return $a > 0 ? ($b > 0 ? 'a' : 'b') : 'c'; // expect: ternary.nested
    }

    public function ternaryInsideAnExpressionOfTheConditionIsNotLookedFor(int $a, int $b) : string
    {
        return ($a > 0 ? $b : 0) > 1 ? 'a' : 'b';
    }

    public function twoSeparateOnes(int $a, int $b) : string
    {
        $first = $a > 0 ? 'a' : 'b';
        $second = $b > 0 ? 'c' : 'd';

        return $first . $second;
    }

    public function coalesceIsFine(?string $a, ?string $b) : string
    {
        return $a ?? $b ?? 'x';
    }
}
