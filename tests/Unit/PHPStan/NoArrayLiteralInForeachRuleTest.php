<?php declare(strict_types=1);

namespace Tests\Unit\PHPStan;

use App\PHPStan\Rules\NoArrayLiteralInForeachRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<NoArrayLiteralInForeachRule>
 */
final class NoArrayLiteralInForeachRuleTest extends RuleTestCase
{
    public function testOnlyAnArrayWrittenInTheHeadIsReported() : void
    {
        $message = 'A foreach goes over an array written in its head: assign the array to a named variable above the loop.';

        $this->analyse(
            [__DIR__ . '/data/app/ForeachOverLiteral.php'],
            [
                [$message, 16],
            ],
        );
    }

    protected function getRule() : Rule
    {
        return new NoArrayLiteralInForeachRule();
    }
}
