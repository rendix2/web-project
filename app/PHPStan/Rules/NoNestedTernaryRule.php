<?php declare(strict_types=1);

namespace App\PHPStan\Rules;

use PhpParser\Node;
use PhpParser\Node\Expr\Ternary;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * No nested ternary operator (AGENTS.md): `$a ? $b : ($c ? $d : $e)` hides the branching structure. Use an if / elseif chain
 * or a small helper method (`match (true)` is forbidden too, see NoMatchTrueRule). (The short `?:` is refused by phpstan-strict-rules, phpcs does not look at either.)
 *
 * @implements Rule<Ternary>
 */
final class NoNestedTernaryRule implements Rule
{
    public function getNodeType() : string
    {
        return Ternary::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope) : array
    {
        $branches = [$node->cond, $node->if, $node->else];

        foreach ($branches as $branch) {
            if ($branch instanceof Ternary) {
                return [
                    RuleErrorBuilder::message('A nested ternary operator: use if / elseif or a helper method (not match (true), that is forbidden too).')
                        ->identifier('ternary.nested')
                        ->line($branch->getStartLine())
                        ->build(),
                ];
            }
        }

        return [];
    }
}
