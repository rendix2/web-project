<?php declare(strict_types=1);

namespace App\PHPStan\Rules;

use PhpParser\Node;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\Match_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * No `match (true)` (AGENTS.md): it is an if / elseif chain in disguise, with conditions in the place of the arms. A `match` compares
 * ONE value with constants (`match ($status) { 'a' => ..., default => ... }`); a chain of conditions is an if / elseif, or a small
 * helper method that returns early.
 *
 * @implements Rule<Match_>
 */
final class NoMatchTrueRule implements Rule
{
    public function getNodeType() : string
    {
        return Match_::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope) : array
    {
        if (!$node->cond instanceof ConstFetch || strtolower($node->cond->name->toString()) !== 'true') {
            return [];
        }

        return [
            RuleErrorBuilder::message('match (true) is an if / elseif chain in disguise: use if / elseif or a helper method with early returns.')
                ->identifier('match.true')
                ->line($node->getStartLine())
                ->build(),
        ];
    }
}
