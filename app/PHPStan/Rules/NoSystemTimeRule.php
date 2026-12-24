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

    /** the units of a relative time ("30 days", "2 weeks") */
    private const string Unit = '(?:sec|second|min|minute|hour|day|weekday|week|fortnight|forthnight|month|year)s?\b';

    /** a time of day alone is today's, a name of a day is the next one; a date after it makes the whole absolute */
    private const string Today = '(?:\\d{1,2}:\\d{2}|(?:mon|tues|wednes|thurs|fri|satur|sun)day\\b)(?!.*\\d{4})';

    /** how a time relative to now begins */
    private const string Relative = '~^\s*(?:[+-]|\d+\s*' . self::Unit . '|' . self::Today
        . '|now|today|tomorrow|yesterday|midnight|noon|first |last |next |previous |this )~i';

    /** the end of a relative time whose number is in a variable: $days . ' days' */
    private const string UnitAfterNumber = '~^\s*' . self::Unit . '~i';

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
        // self::DAYS . ' days': PHPStan knows the whole string
        $known = array_any(
            $scope->getType($argument)
                ->getConstantStrings(),
            fn (ConstantStringType $string) : bool => preg_match(self::Relative, $string->getValue()) === 1,
        );

        if ($known || $this->endsWithUnit($argument)) {
            return true;
        }

        // "-{$seconds} seconds", '-' . $seconds . ' seconds': the type is just a string, the beginning is written out
        while ($argument instanceof Concat) {
            $argument = $argument->left;
        }

        if ($argument instanceof InterpolatedString) {
            $first = $argument->parts[0];

            return $first instanceof InterpolatedStringPart && preg_match(self::Relative, $first->value) === 1;
        }

        return $argument instanceof String_ && preg_match(self::Relative, $argument->value) === 1;
    }

    /** $days . ' days', "{$days} days ago": the number is a variable, the unit is written out right after it */
    private function endsWithUnit(Expr $argument) : bool
    {
        if ($argument instanceof Concat) {
            $last = $argument->right;

            return $last instanceof String_ && preg_match(self::UnitAfterNumber, $last->value) === 1;
        }

        if ($argument instanceof InterpolatedString && count($argument->parts) === 2) {
            [$first, $last] = $argument->parts;

            return !$first instanceof InterpolatedStringPart && $last instanceof InterpolatedStringPart && preg_match(
                self::UnitAfterNumber,
                $last->value
            ) === 1;
        }

        return false;
    }
}
