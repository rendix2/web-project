<?php declare(strict_types=1);

namespace App\PHPStan\Rules;

use Nette\Application\UI\Control;
use Nette\Application\UI\Presenter;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\VerbosityLevel;
use stdClass;

/**
 * @implements Rule<MethodCall>
 */
final class FlashMessageStdClassRule implements Rule
{
    public function getNodeType() : string
    {
        return MethodCall::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope) : array
    {
        if (!$node->name instanceof Node\Identifier || $node->name->toString() !== 'flashMessage') {
            return [];
        }

        $callerType = $scope->getType($node->var);
        $presenterType = new ObjectType(Presenter::class);
        $controlType = new ObjectType(Control::class);

        $isPresenter = $presenterType->isSuperTypeOf($callerType)->yes();
        $isControl = $controlType->isSuperTypeOf($callerType)->yes();

        if (!$isPresenter && !$isControl) {
            return [];
        }

        $args = $node->getArgs();
        if (count($args) === 0) {
            return [];
        }

        $messageArgumentType = $scope->getType($args[0]->value);
        $stdClassType = new ObjectType(stdClass::class);

        // anything that is not surely a \stdClass is refused: a string, ?string, a union with a string and mixed too
        if (!$stdClassType->isSuperTypeOf($messageArgumentType)->yes()) {
            return [
                RuleErrorBuilder::message(
                    'Method flashMessage() should accept first parameter of type \stdClass. flashMessage() was called with '
                    . $messageArgumentType->describe(VerbosityLevel::typeOnly()) . '.'
                )
                    ->identifier('flashMessage.stringNotStdClass')
                    ->build(),
            ];
        }

        return [];
    }
}
