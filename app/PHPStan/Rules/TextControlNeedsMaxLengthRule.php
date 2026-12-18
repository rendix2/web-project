<?php declare(strict_types=1);

namespace App\PHPStan\Rules;

use Nette\Forms\Container;
use PhpParser\Node;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;

/**
 * A text control of a form in `app/` has a maximum length: `$form->addText('name', 'key')->setMaxLength(512)` (or the length as the
 * argument). Without it a text of any length is accepted and fails only in the database (a 500: "value too long for type character
 * varying(512)", Regression/Form/LongTextIsRefusedByTheFormCest). `Forms\IconBootstrapForm` turns the limit into a rule of the server, so it
 * is the one thing every field has to say. The control is made and limited in ONE chain (the statement is read from the top: PHPStan gives
 * a rule no parent of a node), not in two statements.
 *
 * @implements Rule<Stmt>
 */
final class TextControlNeedsMaxLengthRule implements Rule
{
    /** method => position of the argument `maxLength` (null: the method has none) */
    private const array TEXT_CONTROLS = [
        'addText' => 3,
        'addPassword' => 3,
        'addEmail' => null,
        'addTextArea' => null,
    ];

    public function getNodeType() : string
    {
        return Stmt::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope) : array
    {
        if (!str_contains(str_replace('\\', '/', $scope->getFile()), '/app/')) {
            return [];
        }

        $expression = match (true) {
            $node instanceof Expression => $node->expr,
            $node instanceof Return_ => $node->expr,
            default => null,
        };

        if ($expression instanceof Assign) {
            $expression = $expression->expr;
        }

        if (!$expression instanceof MethodCall) {
            return [];
        }

        $chain = [];

        for ($call = $expression; $call instanceof MethodCall; $call = $call->var) {
            $chain[] = $call;
        }

        $hasMaxLength = false;

        foreach ($chain as $link) {
            $hasMaxLength = $hasMaxLength || ($link->name instanceof Node\Identifier && $link->name->toString() === 'setMaxLength');
        }

        $errors = [];

        foreach ($chain as $link) {
            if (!$link->name instanceof Node\Identifier || !array_key_exists($link->name->toString(), self::TEXT_CONTROLS)) {
                continue;
            }

            if (!new ObjectType(Container::class)->isSuperTypeOf($scope->getType($link->var))->yes()) {
                continue;
            }

            if ($hasMaxLength || $this->hasLengthArgument($link, self::TEXT_CONTROLS[$link->name->toString()])) {
                continue;
            }

            $errors[] = RuleErrorBuilder::message(
                sprintf(
                    'The control made by %s() has no maximum length: chain ->setMaxLength(N) (the length of the column) after it.',
                    $link->name->toString(),
                ),
            )
                ->line($link->getStartLine())
                ->identifier('form.textControlWithoutMaxLength')
                ->build();
        }

        return $errors;
    }

    private function hasLengthArgument(MethodCall $call, ?int $position) : bool
    {
        foreach ($call->getArgs() as $index => $argument) {
            if ($argument->name?->toString() === 'maxLength' || ($position !== null && $index === $position && $argument->name === null)) {
                return true;
            }
        }

        return false;
    }
}
