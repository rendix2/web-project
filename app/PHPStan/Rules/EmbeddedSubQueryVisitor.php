<?php declare(strict_types=1);

namespace App\PHPStan\Rules;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\NodeFinder;
use PhpParser\NodeVisitorAbstract;

/**
 * Marks the calls that build a sub-query: a builder whose getDQL() is put into a condition (or `exists()` / `in()` ...) of another
 * one, in the same function. Its parameters are set on the outer builder, so QueryBuilderStyleRule does not ask them after its
 * conditions. A rule sees one node only, the whole function is seen here (registered as `phpstan.parser.richParserNodeVisitor`).
 */
final class EmbeddedSubQueryVisitor extends NodeVisitorAbstract
{
    public const string ATTRIBUTE = 'embeddedSubQuery';

    private const array Consumers = [
        'where',
        'andWhere',
        'orWhere',
        'having',
        'andHaving',
        'orHaving',
        'exists',
        'in',
        'notIn',
        'all',
        'any',
        'some',
    ];

    public function enterNode(Node $node) : null
    {
        if (!$node instanceof Node\FunctionLike) {
            return null;
        }

        $statements = $node->getStmts() ?? [];
        $finder = new NodeFinder();
        $calls = $finder->findInstanceOf($statements, MethodCall::class);
        $variables = [];

        foreach ($calls as $call) {
            if (!in_array($this->name($call), self::Consumers, true)) {
                continue;
            }

            foreach ($finder->findInstanceOf($call->args, MethodCall::class) as $inner) {
                if ($this->name($inner) !== 'getDQL') {
                    continue;
                }

                $root = $this->root($inner);

                if ($root instanceof Variable && is_string($root->name) && $root->name !== 'this') {
                    $variables[$root->name] = true;
                } else {
                    $this->mark($inner);
                }
            }
        }

        foreach ($finder->findInstanceOf($statements, Assign::class) as $assign) {
            if ($assign->var instanceof Variable && is_string($assign->var->name) && isset($variables[$assign->var->name])
                && $assign->expr instanceof MethodCall) {
                $this->mark($assign->expr);
            }
        }

        foreach ($calls as $call) {
            $root = $this->root($call);

            if ($root instanceof Variable && is_string($root->name) && isset($variables[$root->name])) {
                $this->mark($call);
            }
        }

        return null;
    }

    private function mark(MethodCall $call) : void
    {
        for ($current = $call; $current instanceof MethodCall; $current = $current->var) {
            $current->setAttribute(self::ATTRIBUTE, true);
        }
    }

    private function root(MethodCall $call) : Expr
    {
        $current = $call;

        while ($current instanceof MethodCall) {
            $current = $current->var;
        }

        return $current;
    }

    private function name(MethodCall $call) : ?string
    {
        return $call->name instanceof Node\Identifier ? $call->name->toString() : null;
    }
}
