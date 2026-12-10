<?php declare(strict_types=1);

namespace App\PHPStan\Rules;

use PhpParser\Node;
use PhpParser\Node\Stmt\Switch_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * No `switch` (AGENTS.md): `match` compares strictly, has no fall through, returns a value and fails on an unhandled one. For
 * statements instead of a value: `match` with method calls as arms, or if / elseif.
 *
 * @implements Rule<Switch_>
 */
final class NoSwitchRule implements Rule
{
    public function getNodeType() : string
    {
        return Switch_::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope) : array
    {
        return [
            RuleErrorBuilder::message('switch is not used: use match (strict, no fall through) or if / elseif.')
                ->identifier('switch.used')
                ->line($node->getStartLine())
                ->build(),
        ];
    }
}
