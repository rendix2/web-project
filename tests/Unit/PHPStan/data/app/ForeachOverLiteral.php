<?php declare(strict_types=1);

namespace Fixture;

class ForeachOverLiteral
{
    public function run() : int
    {
        $count = 0;
        $items = [1, 2];

        foreach ($items as $item) {
            $count += $item;
        }

        foreach ([3, 4] as $item) {
            $count += $item;
        }

        foreach (array_keys([5 => 1]) as $item) {
            $count += $item;
        }

        return $count;
    }
}
