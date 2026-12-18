<?php declare(strict_types=1);

namespace App\PHPStan\Rules;

use PhpParser\Node;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Stmt\Foreach_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * A `foreach` goes over a variable, not over an array written in its head (decided by the user 2026-12-18):
 *
 *     $directives = ["default-src 'self'", "object-src 'none'"];
 *
 *     foreach ($directives as $directive) {
 *
 * The data gets a name (what it is), the loop stays one short line, and the array can be formatted like any other. Applies to `app/` and
 * `tests/`.
 *
 * @implements Rule<Foreach_>
 */
final class NoArrayLiteralInForeachRule implements Rule
{
    public function getNodeType() : string
    {
        return Foreach_::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope) : array
    {
        if (!$node->expr instanceof Array_) {
            return [];
        }

        return [
            RuleErrorBuilder::message('A foreach goes over an array written in its head: assign the array to a named variable above the loop.')
                ->identifier('app.arrayLiteralInForeach')
                ->line($node->getStartLine())
                ->build(),
        ];
    }
}
