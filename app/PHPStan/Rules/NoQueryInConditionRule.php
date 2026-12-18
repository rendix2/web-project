<?php declare(strict_types=1);

namespace App\PHPStan\Rules;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder as DbalQueryBuilder;
use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ObjectRepository;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Stmt\ElseIf_;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\While_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;

/**
 * A query does not stand in a condition (decided by the user 2026-12-18): the condition of `if`, `elseif`, `while` and of a ternary
 * contains no call on the EntityManager, a repository, a QueryBuilder, a Query or the DBAL connection. The query is run first and its
 * result is named:
 *
 *     $device = $this->em->getRepository(X::class)->findOneBy([...]);
 *
 *     if ($device === null) {
 *
 * A query in a condition hides that the database is asked (and how often), cannot be named, and its result cannot be used in the branch.
 * Applies to `app/` only.
 *
 * @implements Rule<Node>
 */
final class NoQueryInConditionRule implements Rule
{
    private const array QUERY_TYPES = [
        EntityManagerInterface::class,
        ObjectRepository::class,
        QueryBuilder::class,
        DbalQueryBuilder::class,
        AbstractQuery::class,
        Connection::class,
    ];

    public function getNodeType() : string
    {
        return Node::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope) : array
    {
        if (!str_contains(str_replace('\\', '/', $scope->getFile()), '/app/')) {
            return [];
        }

        $condition = match (true) {
            $node instanceof If_, $node instanceof ElseIf_, $node instanceof While_, $node instanceof Ternary => $node->cond,
            default => null,
        };

        if (!$condition instanceof Expr) {
            return [];
        }

        foreach (new NodeFinder()->findInstanceOf($condition, MethodCall::class) as $call) {
            if ($this->isQuery($call, $scope)) {
                return [
                    RuleErrorBuilder::message('A query stands in a condition: run it first and name the result (a variable), then test the variable.')
                        ->identifier('app.queryInCondition')
                        ->line($call->getStartLine())
                        ->build(),
                ];
            }
        }

        return [];
    }

    private function isQuery(MethodCall $call, Scope $scope) : bool
    {
        $type = $scope->getType($call->var);

        foreach (self::QUERY_TYPES as $class) {
            if (new ObjectType($class)->isSuperTypeOf($type)->yes()) {
                return true;
            }
        }

        return false;
    }
}
