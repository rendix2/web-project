<?php declare(strict_types=1);

namespace Tests\Support\Data\EntityMapping;

/**
 * Fixtures of EntityMappingRule: a line with `// expect: <identifier>` must be reported with exactly that identifier, no other line
 * may be reported (tests/Unit/EntityMappingRuleCest). Excluded from the analysis of the application.
 */
class NotAnEntity
{
    public int $x = 0;

    protected string $y;
}
