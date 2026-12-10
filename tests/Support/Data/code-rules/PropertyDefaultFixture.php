<?php declare(strict_types=1);

namespace Tests\Support\Data\CodeRules;

class PropertyDefaultFixture extends PropertyDefaultParent
{
    public static int $counter = 0;

    /** expect: property.initialisedAtDeclaration */
    public string $label = '';

    /** expect: property.initialisedAtDeclaration */
    public ?string $name = null;

    public int $assigned;

    #[\Override]
    protected string $mode = 'a property of the parent is fine';

    public function __construct(
        public readonly int $promoted = 5,
    )
    {
        parent::__construct();

        $this->assigned = 0;
    }
}
