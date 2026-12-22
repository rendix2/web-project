<?php declare(strict_types=1);

namespace App\PHPStan\Rules;

use Nette\Forms\Container;
use PhpParser\Node;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\ClassConstFetch;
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
 * A text control of a form in `app/` has a maximum length checked by the server:
 * `$form->addText('name', 'key')->addRule(Form::MaxLength, 'forms.error.maxLength', 512)`. Without it a text of any length is accepted and
 * fails only in the database (a 500: "value too long for type character varying(512)", Regression/Form/LongTextIsRefusedByTheFormCest).
 * `setMaxLength()` and the `maxLength` argument of `addText()` are only the `maxlength` attribute of the browser (nette/forms 3.3), they do
 * not count. The control is made and limited in ONE chain (the statement is read from the top: PHPStan gives a rule no parent of a node),
 * not in two statements. Looked at: Nette and Contributte have the rule itself (`Form::MaxLength`; `Form::Length` may have only a minimum, so it does not count), this class only demands it.
 *
 * @implements Rule<Stmt>
 */
final class TextControlNeedsMaxLengthRule implements Rule
{
    private const array TEXT_CONTROLS = [
        'addText',
        'addPassword',
        'addEmail',
        'addTextArea',
    ];

    private const array LENGTH_RULES = [
        'MaxLength',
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

        $expression = null;

        if ($node instanceof Expression || $node instanceof Return_) {
            $expression = $node->expr;
        }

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
            $hasMaxLength = $hasMaxLength || $this->isLengthRule($link);
        }

        $errors = [];

        foreach ($chain as $link) {
            if (!$link->name instanceof Node\Identifier || !in_array($link->name->toString(), self::TEXT_CONTROLS, true)) {
                continue;
            }

            if (!new ObjectType(Container::class)->isSuperTypeOf($scope->getType($link->var))->yes()) {
                continue;
            }

            if ($hasMaxLength) {
                continue;
            }

            $errors[] = RuleErrorBuilder::message(
                sprintf(
                    'The control made by %s() has no maximum length: chain ->addRule(Form::MaxLength, \'forms.error.maxLength\', N) '
                    . '(the length of the column) after it.',
                    $link->name->toString(),
                ),
            )
                ->line($link->getStartLine())
                ->identifier('form.textControlWithoutMaxLength')
                ->build();
        }

        return $errors;
    }

    private function isLengthRule(MethodCall $call) : bool
    {
        if (!$call->name instanceof Node\Identifier || $call->name->toString() !== 'addRule') {
            return false;
        }

        $arguments = $call->getArgs();

        if ($arguments === []) {
            return false;
        }

        $validator = $arguments[0]->value;

        return $validator instanceof ClassConstFetch
            && $validator->name instanceof Node\Identifier
            && in_array($validator->name->toString(), self::LENGTH_RULES, true);
    }
}
