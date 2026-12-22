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
        $rule = 'chain ->addRule(Form::MaxLength, \'forms.error.maxLength\', N) (the length of the column) after it.';
        $message = 'The control made by %s() has no maximum length: ' . $rule;

        // the fixture is in tests/, the rule looks at app/ only: it is copied to a path with /app/ in it
        $this->analyse(
            [__DIR__ . '/data/app/TextControls.php'],
            [
                [sprintf($message, 'addText'), 14],
                [sprintf($message, 'addText'), 15],
                [sprintf($message, 'addText'), 16],
                [sprintf($message, 'addText'), 17],
                [sprintf($message, 'addText'), 19],
                [sprintf($message, 'addEmail'), 20],
                [sprintf($message, 'addPassword'), 21],
                [sprintf($message, 'addTextArea'), 23],
                [sprintf($message, 'addText'), 25],
                [sprintf($message, 'addText'), 27],
            ],
        );
    }

    protected function getRule() : Rule
    {
        return new TextControlNeedsMaxLengthRule();
    }
}
