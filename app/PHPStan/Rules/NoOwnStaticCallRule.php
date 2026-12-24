<?php declare(strict_types=1);

namespace App\PHPStan\Rules;

use PhpParser\Node;
use PhpParser\Node\Expr\StaticCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * No static call of our own code (AGENTS.md "No static calls, never"): every behaviour is an instance method of a service that is
 * constructor-injected, so it can be mocked and replaced. Fine: class constants and enum cases (`Foo::BAR` is no call), `new`, the
 * static API of a vendor library (it is not our namespace; also a static method that an own class only INHERITS from a vendor
 * class, e.g. Nutgram `Conversation::begin()` - what decides is the class that declares the method), `self::` / `static::` /
 * `parent::` (also `parent::__construct()`), and the built-in static methods of an enum (`from()`, `tryFrom()`, `cases()`).
 *
 * The legacy helpers that still have static methods (about 180 calls) are listed in `allowedClasses`: the list only shrinks, a call
 * of any other own class is reported (`staticCall.own`).
 *
 * @implements Rule<StaticCall>
 */
final readonly class NoOwnStaticCallRule implements Rule
{
    /**
     * @param list<string> $ownNamespaces the namespaces of our own code (with the closing backslash)
     * @param list<string> $allowedClasses the legacy classes whose static methods may still be called
     */
    public function __construct(
        private ReflectionProvider $reflectionProvider,
        private array $ownNamespaces,
        private array $allowedClasses,
    )
    {
    }

    public function getNodeType() : string
    {
        return StaticCall::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope) : array
    {
        if (!$node->class instanceof Node\Name || !$node->name instanceof Node\Identifier) {
            return [];
        }

        $class = $node->class->toString();

        if (in_array(strtolower($class), ['self', 'static', 'parent'], true) || in_array($class, $this->allowedClasses, true) || !$this->isOwn($class)) {
            return [];
        }

        if ($this->reflectionProvider->hasClass($class)) {
            $reflection = $this->reflectionProvider->getClass($class);
            $method = $node->name->toString();

            if ($reflection->isEnum()) {
                return [];
            }

            if ($reflection->hasNativeMethod($method) && !$this->isOwn($reflection->getNativeMethod($method)->getDeclaringClass()->getName())) {
                return [];
            }
        }

        return [
            RuleErrorBuilder::message(
                $class . '::' . $node->name->toString() . '() is a static call of our own code: make it an instance method of an injected service.'
            )
                ->identifier('staticCall.own')
                ->line(
                    $node->name
                        ->getStartLine(),
                )
                ->build(),
        ];
    }

    private function isOwn(string $class) : bool
    {
        return array_any($this->ownNamespaces, fn (string $namespace) : bool => str_starts_with($class, $namespace));
    }
}
