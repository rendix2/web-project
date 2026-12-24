<?php declare(strict_types=1);

namespace App\PHPStan\Rules;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Nette\Utils\Strings;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Scalar\InterpolatedString;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;

/**
 * The shape of a Doctrine query (AGENTS.md "Doctrine QueryBuilder style"):
 *
 * `$em->getRepository(X::class)->createQueryBuilder('_x')->select('_x')->addSelect('_y')->leftJoin('_x.y', '_y')->where('...')
 * ->setParameter('a', $a)->andWhere('...')->setParameter('b', $b)`
 *
 * - a query starts at a repository with an alias, not at `$em->createQueryBuilder()->from()`
 * - `select()` / `addSelect()` takes ONE alias; every join has its `addSelect()` directly in front of it (a query that selects
 *   scalars / aggregates is exempt: nothing is hydrated)
 * - a parameter is set directly after the condition that uses it, not collected at the end of the chain (a sub-query put into another
 *   builder by getDQL() takes its parameters from that one: EmbeddedSubQueryVisitor)
 * - a condition is one comparison: a compound one (AND / OR outside of a subquery) is built with `$qb->expr()->andX()` / `orX()` /
 *   `in()`, and no variable is ever concatenated or interpolated into the DQL (a value is a parameter)
 *
 * @implements Rule<MethodCall>
 */
final class QueryBuilderStyleRule implements Rule
{
    private const array ConditionMethods = ['where', 'andWhere', 'orWhere', 'having', 'andHaving', 'orHaving'];

    private const array JoinMethods = ['join', 'innerJoin', 'leftJoin'];

    private const array SelectMethods = ['select', 'addSelect'];

    public function getNodeType() : string
    {
        return MethodCall::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope) : array
    {
        if (!$node->name instanceof Node\Identifier) {
            return [];
        }

        $method = $node->name->toString();
        $callerType = $scope->getType($node->var);

        if ($method === 'createQueryBuilder') {
            return new ObjectType(EntityManagerInterface::class)->isSuperTypeOf($callerType)->yes()
                ? [$this->error(
                    $node,
                    'queryBuilder.noRepository',
                    'Start a query at the repository: $em->getRepository(X::class)->createQueryBuilder(\'_x\'), not $em->createQueryBuilder()->from().'
                )]
                : [];
        }

        if (!new ObjectType(QueryBuilder::class)->isSuperTypeOf($callerType)->yes()) {
            return [];
        }

        $errors = [];

        if (in_array($method, self::SelectMethods, true) && count($node->getArgs()) > 1) {
            $errors[] = $this->error(
                $node,
                'queryBuilder.selectOneAlias',
                $method . '() takes one alias; use a ->addSelect() for each (directly in front of its join).'
            );
        }

        if (in_array($method, self::JoinMethods, true)) {
            $errors = [...$errors, ...$this->joinErrors($node)];
        }

        if (in_array($method, self::ConditionMethods, true)) {
            $errors = [...$errors, ...$this->conditionErrors($node)];
        }

        return [...$errors, ...$this->parameterErrors($node)];
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private function joinErrors(MethodCall $join) : array
    {
        $args = $join->getArgs();
        $alias = isset($args[1]) && $args[1]->value instanceof String_ ? $args[1]->value->value : null;

        if ($alias === null || $this->selectsScalars($join)) {
            return [];
        }

        $previous = $join->var;

        if ($previous instanceof MethodCall
            && $previous->name instanceof Node\Identifier
            && in_array($previous->name->toString(), self::SelectMethods, true)
            && $this->stringArgument($previous, 0) === $alias) {
            return [];
        }

        return [$this->error(
            $join,
            'queryBuilder.joinWithoutSelect',
            'The join of \'' . $alias . '\' needs ->addSelect(\'' . $alias . '\') directly in front of it '
                . '(a join that is not selected leaves a lazy proxy: N+1).'
        )];
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private function conditionErrors(MethodCall $condition) : array
    {
        $argument = $condition->getArgs()[0]->value ?? null;

        if ($argument === null) {
            return [];
        }

        if ($this->hasVariable($argument)) {
            return [$this->error(
                $condition,
                'queryBuilder.variableInCondition',
                'Do not put a variable into the DQL of a condition: the value is a parameter (->setParameter()), a list is IN (:ids).'
            )];
        }

        $text = $this->text($argument);

        if ($text !== null && $this->hasTopLevelAndOr($text)) {
            return [$this->error(
                $condition,
                'queryBuilder.compoundCondition',
                'Build a compound condition with $qb->expr()->andX() / orX() / in(), not with AND / OR in a string '
                . '(a subquery in parentheses may keep its own).'
            )];
        }

        return [];
    }

    /**
     * A parameter of a condition is set directly after it: where() -> setParameter() -> andWhere() -> setParameter().
     *
     * @return list<IdentifierRuleError>
     */
    private function parameterErrors(MethodCall $call) : array
    {
        if ($call->getAttribute(EmbeddedSubQueryVisitor::ATTRIBUTE) === true) {
            return [];
        }

        if ($call->name instanceof Node\Identifier && $call->name->toString() === 'setParameter') {
            return [];
        }

        $set = [];
        $previous = $call->var;

        while ($previous instanceof MethodCall && $previous->name instanceof Node\Identifier && $previous->name->toString() === 'setParameter') {
            $name = $this->stringArgument($previous, 0);

            if ($name !== null) {
                $set[] = ltrim($name, ':');
            }

            $previous = $previous->var;
        }

        if (!$previous instanceof MethodCall || !$previous->name instanceof Node\Identifier || !in_array(
            $previous->name->toString(),
            self::ConditionMethods,
            true
        )) {
            return [];
        }

        $argument = $previous->getArgs()[0]->value ?? null;
        $text = $argument === null ? null : $this->text($argument);

        if ($text === null) {
            return [];
        }

        $missing = array_values(array_diff($this->parameters($text), $set));

        if ($missing === []) {
            return [];
        }

        return [$this->error(
            $call,
            'queryBuilder.parameterNotAfterCondition',
            'Set :' . implode(', :', $missing) . ' with ->setParameter() directly after the condition of line ' . $this->line(
                $previous
            ) . ' (->where()->setParameter()->andWhere()->setParameter()).'
        )];
    }

    /**
     * A query that selects a scalar / an aggregate (`_town.name`, `COUNT(...)`) hydrates nothing, so its joins need no addSelect.
     */
    private function selectsScalars(MethodCall $call) : bool
    {
        $current = $call->var;

        while ($current instanceof MethodCall) {
            if ($current->name instanceof Node\Identifier && in_array($current->name->toString(), self::SelectMethods, true)) {
                foreach ($current->getArgs() as $arg) {
                    if ($arg->value instanceof String_ && (str_contains($arg->value->value, '.') || str_contains($arg->value->value, '('))) {
                        return true;
                    }
                }
            }

            $current = $current->var;
        }

        return false;
    }

    /**
     * The line of the method name: a call in a chain starts where the whole chain starts, the name is on its own line.
     */
    private function line(MethodCall $call) : int
    {
        return $call->name->getStartLine();
    }

    private function stringArgument(MethodCall $call, int $position) : ?string
    {
        $value = $call->getArgs()[$position]->value ?? null;

        return $value instanceof String_ ? $value->value : null;
    }

    /**
     * A variable (anything that is not a literal, a class constant or a constant) concatenated or interpolated into a string.
     */
    private function hasVariable(Expr $expression) : bool
    {
        if ($expression instanceof InterpolatedString) {
            return array_any($expression->parts, fn (Expr|InterpolatedStringPart $part) : bool => !$part instanceof InterpolatedStringPart);
        }

        return $expression instanceof Concat && ($this->isVariablePart($expression->left) || $this->isVariablePart($expression->right));
    }

    private function isVariablePart(Expr $part) : bool
    {
        if ($part instanceof Concat) {
            return $this->hasVariable($part);
        }

        return !$part instanceof String_ && !$part instanceof ClassConstFetch && !$part instanceof ConstFetch;
    }

    /**
     * The DQL text of a condition with every non-literal part replaced by `X`; null when it is not a string at all (`$qb->expr()`).
     */
    private function text(Expr $expression) : ?string
    {
        if ($expression instanceof String_) {
            return $expression->value;
        }

        if ($expression instanceof Concat) {
            $left = $this->text($expression->left);
            $right = $this->text($expression->right);

            return $left === null && $right === null ? null : ($left ?? 'X') . ($right ?? 'X');
        }

        if ($expression instanceof InterpolatedString) {
            return implode(
                '',
                array_map(static fn (Node $part) : string => $part instanceof Node\InterpolatedStringPart ? $part->value : 'X', $expression->parts)
            );
        }

        if ($expression instanceof ClassConstFetch || $expression instanceof ConstFetch) {
            return 'X';
        }

        return null;
    }

    /**
     * @return list<string> the named parameters (`:name`) outside of the quoted literals
     */
    private function parameters(string $text) : array
    {
        $withoutLiterals = Strings::replace($text, "~'(?:[^'\\\\]|\\\\.)*'~", "''");
        preg_match_all('~:([A-Za-z_][A-Za-z0-9_]*)~', $withoutLiterals, $matches);

        return array_values(array_unique($matches[1]));
    }

    /**
     * AND / OR outside of parentheses (a subquery `EXISTS (... WHERE a OR b)` and `IN (...)` are inside them); the AND of
     * `BETWEEN x AND y` is part of one comparison.
     */
    private function hasTopLevelAndOr(string $text) : bool
    {
        $withoutLiterals = Strings::replace($text, "~'(?:[^'\\\\]|\\\\.)*'~", "''");
        $withoutBetween = Strings::replace($withoutLiterals, '~\bBETWEEN\s+\S+\s+AND\b~i', 'BETWEEN X');
        $depth = 0;
        $top = '';

        foreach (str_split($withoutBetween) as $character) {
            if ($character === '(') {
                $depth++;
            } elseif ($character === ')') {
                $depth--;
            } elseif ($depth === 0) {
                $top .= $character;
            }
        }

        return preg_match('~\b(?:AND|OR)\b~i', $top) === 1;
    }

    private function error(MethodCall $call, string $identifier, string $message) : IdentifierRuleError
    {
        return RuleErrorBuilder::message($message)
            ->identifier($identifier)
            ->line($this->line($call))
            ->build();
    }
}
