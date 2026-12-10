<?php declare(strict_types=1);

namespace Tests\Support\Data\CodeRules;

class PropertyDefaultParent
{
    protected string $mode;

    public function __construct()
    {
        $this->mode = 'parent';
    }
}
