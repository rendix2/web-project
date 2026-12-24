<?php declare(strict_types=1);

namespace App\PHPStan\Rules;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\InterpolatedString;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\Constant\ConstantStringType;

/**
 * The application asks the injected `Psr\Clock\ClockInterface` what time it is (AGENTS.md), never the system: no
 * `new DateTime(Immutable)` without an argument or with a time relative to now, no `time()`, `microtime()`, `date()`,
 * `strtotime()` without a base (`hrtime()` is fine: it measures a duration, not the calendar time). An entity gets the moment as a
 * constructor argument. Tests, fixtures and migrations may use the system time, and so may
 * `Service\SystemClock` (the one class that reads it, the implementation of the interface).
 *
 * @implements Rule<Expr>
 */
final class NoSystemTimeRule implements Rule
{
    private const array DateClasses = ['datetime', 'datetimeimmutable', 'nette\\utils\\datetime'];

    /** function => the number of arguments from which it no longer reads the clock */
    private const array Functions = [
        'time' => 1,
        // with or without the argument it is the calendar time
        'microtime' => 2,
        'date' => 2,
        'strtotime' => 2,
        'date_create' => 1,
        'date_create_immutable' => 1,
    ];

    /** how a time relative to now begins */
    private const string Relative = '~^\s*(?:[+-]|now|today|tomorrow|yesterday|midnight|noon|first |last |next |previous |this )~i';

    public function getNodeType() : string
    {
        return Expr::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope) : array
    {
        $path = str_replace('\\', '/', $scope->getFile());

        if (preg_match('~/(?:Database/(?:Fixtures|Migrations)|Service/SystemClock\.php|tests/(?!Support/Data/code-rules/))~', $path) === 1) {
            return [];
        }

        $used = null;

        if ($node instanceof New_ && $node->class instanceof Name) {
            $class = $scope->resolveName($node->class);

            if (in_array(strtolower($class), self::DateClasses, true)) {
                $argument = $node->getArgs()[0]->value ?? null;

                if ($argument === null || $this->isRelative($argument, $scope)) {
                    $used = 'new ' . $class;
                }
            }
        } elseif ($node instanceof FuncCall && $node->name instanceof Name) {
            $function = $node->name->toLowerString();

            if (isset(self::Functions[$function]) && count($node->getArgs()) < self::Functions[$function]) {
                $used = $function . '()';
            }
        }

        if ($used === null) {
            return [];
        }

        return [
            RuleErrorBuilder::message($used . ' reads the system time: ask the injected ClockInterface ($this->clock->now()).')
                ->identifier('time.system')
                ->line($node->getStartLine())
                ->build(),
        ];
    }

    private function isRelative(Expr $argument, Scope $scope) : bool
    {
        // "-{$seconds} seconds", '-' . $seconds . ' seconds': the type is just a string, the beginning is written out
        while ($argument instanceof Concat) {
            $argument = $argument->left;
        }

        if ($argument instanceof InterpolatedString) {
            $first = $argument->parts[0];

            return $first instanceof InterpolatedStringPart && preg_match(self::Relative, $first->value) === 1;
        }

        if ($argument instanceof String_) {
            return preg_match(self::Relative, $argument->value) === 1;
        }

        return array_any(
            $scope->getType($argument)
                ->getConstantStrings(),
            fn (ConstantStringType $string) : bool => preg_match(self::Relative, $string->getValue()) === 1,
        );
    }
}
