<?php declare(strict_types=1);

namespace Tests\Unit\PHPStan;

use App\PHPStan\Rules\NoQueryInConditionRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<NoQueryInConditionRule>
 */
final class NoQueryInConditionRuleTest extends RuleTestCase
{
    public function testQueryInConditionIsReported() : void
    {
        $message = 'A query stands in a condition: run it first and name the result (a variable), then test the variable.';

        $this->analyse(
            [__DIR__ . '/data/app/QueryInCondition.php'],
            [
                [$message, 15],
                [$message, 25],
                [$message, 27],
            ],
        );
    }

    protected function getRule() : Rule
    {
        return new NoQueryInConditionRule();
    }
}
