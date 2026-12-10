<?php declare(strict_types=1);

namespace App\PHPStan\Rules;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Properties are initialised in the constructor, never at the declaration (AGENTS.md): `private array $items;` +
 * `$this->items = [];` in `__construct()` (a Codeception / PHPUnit test: in `_before()`), not `private array $items = [];`.
 *
 * Not reported (the declared default is needed there):
 * - a static property (no constructor can set it), a promoted constructor parameter (its default belongs to the parameter);
 * - a property that redeclares one of a parent class (`$config` of a Codeception module: the parent library reads the default);
 * - `#[Persistent]` / `#[Parameter]` of a presenter or a component (Nette reads the declared default);
 * - a NOT MAPPED property of a Doctrine entity / embeddable: Doctrine creates a loaded object without the constructor, so the
 *   property would stay uninitialised (a mapped one is filled by the hydration and is assigned in the constructor).
 *
 * @implements Rule<InClassNode>
 */
final class NoPropertyDefaultRule implements Rule
{
    public function getNodeType() : string
    {
        return InClassNode::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope) : array
    {
        $parent = $node->getClassReflection()->getParentClass();
        $isEntity = $this->hasAttribute($node->getOriginalNode()->attrGroups, ['Entity', 'Embeddable', 'MappedSuperclass']);
        $errors = [];

        foreach ($node->getOriginalNode()->getProperties() as $property) {
            if ($property->isStatic() || $this->hasAttribute($property->attrGroups, ['Persistent', 'Parameter'])) {
                continue;
            }

            if ($isEntity && !$this->hasAttribute($property->attrGroups, ['Column', 'ManyToOne', 'OneToOne', 'OneToMany', 'ManyToMany', 'Embedded'])) {
                continue;
            }

            foreach ($property->props as $item) {
                $name = $item->name->toString();

                if ($item->default === null || ($parent !== null && $parent->hasNativeProperty($name))) {
                    continue;
                }

                $errors[] = RuleErrorBuilder::message('Property $' . $name . ' is initialised at the declaration: assign it in the constructor.')
                    ->identifier('property.initialisedAtDeclaration')
                    ->line($item->getStartLine())
                    ->build();
            }
        }

        return $errors;
    }

    /**
     * @param array<Node\AttributeGroup> $groups
     * @param list<string> $names short names of the attribute classes
     */
    private function hasAttribute(array $groups, array $names) : bool
    {
        foreach ($groups as $group) {
            foreach ($group->attrs as $attribute) {
                if (in_array($attribute->name->getLast(), $names, true)) {
                    return true;
                }
            }
        }

        return false;
    }
}
