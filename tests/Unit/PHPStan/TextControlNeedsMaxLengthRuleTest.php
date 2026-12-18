<?php declare(strict_types=1);

namespace Tests\Unit\PHPStan;

use App\PHPStan\Rules\TextControlNeedsMaxLengthRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<TextControlNeedsMaxLengthRule>
 */
final class TextControlNeedsMaxLengthRuleTest extends RuleTestCase
{
    public function testOnlyControlsWithoutLengthAreReported() : void
    {
        $message = 'The control made by %s() has no maximum length: chain ->setMaxLength(N) (the length of the column) after it.';

        // the fixture is in tests/, the rule looks at app/ only: it is copied to a path with /app/ in it
        $this->analyse(
            [__DIR__ . '/data/app/TextControls.php'],
            [
                [sprintf($message, 'addText'), 17],
                [sprintf($message, 'addEmail'), 18],
                [sprintf($message, 'addPassword'), 19],
                [sprintf($message, 'addTextArea'), 21],
                [sprintf($message, 'addText'), 24],
            ],
        );
    }

    protected function getRule() : Rule
    {
        return new TextControlNeedsMaxLengthRule();
    }
}
