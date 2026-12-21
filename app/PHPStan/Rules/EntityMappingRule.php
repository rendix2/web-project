<?php declare(strict_types=1);

namespace App\PHPStan\Rules;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\Index;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToMany;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\OneToMany;
use Doctrine\ORM\Mapping\OneToOne;
use Doctrine\ORM\Mapping\Table;
use Doctrine\ORM\Mapping\UniqueConstraint;
use PhpParser\Node;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionProperty;

/**
 * How a Doctrine entity (`#[Entity]`) is mapped (AGENTS.md "Doctrine entity mapping"). Every check has an identifier and is switched
 * on in the `checks` of the service definition, so the rule gets stricter step by step: a check is added to `phpstan.neon` when the
 * last violation of it is fixed (the baseline stays empty).
 *
 * - `entity.dateTimeWithoutZone`: a time is `Types::DATETIMETZ_IMMUTABLE` (timestamptz), not `datetime` / `datetime_immutable` /
 *   `datetimetz` (a date without a time of the day, `Types::DATE_IMMUTABLE`, is fine)
 * - `entity.propertyNotPublic`: an entity has public properties (no getters / setters)
 * - `entity.columnWithoutComment`: every `#[Column]` and `#[JoinColumn]` has `options: ['comment' => '...']`, an owning
 *   `#[ManyToOne]` / `#[OneToOne]` has a `#[JoinColumn]` to carry it
 * - `entity.tableWithoutComment`: `#[Table(name: '...', options: ['comment' => '...'])]`
 * - `entity.withoutPrimaryKey`: at least one `#[Id]` (a composite key has an `#[Id]` on each of its properties)
 * - `entity.indexName`: an `#[Index]` is named `K__...`, a `#[UniqueConstraint]` `UK__...` (never a generated `IDX_` / `UNIQ_`, so no
 *   `unique: true` on a column either); `#[Table(indexes:, uniqueConstraints:)]` is deprecated (no effect), use the attributes
 * - `entity.eagerFetch`: no `fetch: 'EAGER'` on an association (a hidden query; a relation is loaded by `addSelect` + join)
 * - `entity.collectionNotInitialised`: a `#[OneToMany]` / `#[ManyToMany]` property is `new ArrayCollection()` in the constructor
 * - `entity.nullableNotInitialised`: a nullable property without a default is assigned (`null`) in the constructor (an
 *   uninitialised typed property throws when it is read)
 * - `entity.stringWithoutLength`: a `Types::STRING` column has a `length` (the silent default is 255)
 * - `entity.nameNotExplicit`: `#[Table]`, `#[Column]` and `#[JoinColumn]` carry their `name:` (never derived from the property)
 *
 * @implements Rule<InClassNode>
 */
final readonly class EntityMappingRule implements Rule
{
    // the names of the DBAL types (the constants Types::DATETIME_* are deprecated in DBAL 4)
    private const array DateTimeWithoutZone = ['datetime', 'datetime_immutable', 'datetimetz'];

    /**
     * @param list<string> $checks the identifiers (above) that are switched on
     */
    public function __construct(
        private array $checks,
    )
    {
    }

    public function getNodeType() : string
    {
        return InClassNode::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope) : array
    {
        $class = $node->getClassReflection()->getNativeReflection();

        if ($class->getAttributes(Entity::class) === []) {
            return [];
        }

        $classNode = $node->getOriginalNode();
        $classLine = ($classNode->name ?? $classNode)->getStartLine();
        $errors = [];

        if ($this->enabled('entity.tableWithoutComment') || $this->enabled('entity.nameNotExplicit')) {
            $errors = [...$errors, ...$this->tableErrors($class, $classLine)];
        }

        if ($this->enabled('entity.withoutPrimaryKey')) {
            $errors = [...$errors, ...$this->primaryKeyErrors($class, $classLine)];
        }

        $errors = [...$errors, ...$this->indexErrors($class, $classLine)];
        $assigned = $this->constructorAssignments($classNode);

        foreach ($class->getProperties() as $property) {
            if ($property->getDeclaringClass()->getName() !== $class->getName() || $property->isStatic()) {
                continue;
            }

            $errors = [...$errors, ...$this->propertyErrors($property, $assigned)];
        }

        return $errors;
    }

    /**
     * @param ReflectionClass<covariant object> $class
     * @return list<IdentifierRuleError>
     */
    private function tableErrors(ReflectionClass $class, int $classLine) : array
    {
        $tables = $class->getAttributes(Table::class);
        $errors = [];

        if ($this->enabled('entity.tableWithoutComment') && ($tables === [] || !$this->hasComment($tables[0]))) {
            $errors[] = $this->error(
                'entity.tableWithoutComment',
                $classLine,
                'The table of ' . $class->getShortName() . ' has no comment: #[Table(name: \'...\', options: [\'comment\' => \'...\'])].'
            );
        }

        if ($this->enabled('entity.nameNotExplicit') && ($tables === [] || !isset($tables[0]->getArguments()['name']))) {
            $errors[] = $this->error(
                'entity.nameNotExplicit',
                $classLine,
                $class->getShortName() . ' has no #[Table(name: \'...\')]: the table name is written out.'
            );
        }

        return $errors;
    }

    /**
     * @param ReflectionClass<covariant object> $class
     * @return list<IdentifierRuleError>
     */
    private function indexErrors(ReflectionClass $class, int $classLine) : array
    {
        if (!$this->enabled('entity.indexName')) {
            return [];
        }

        $errors = [];
        $short = $class->getShortName();

        $indexKinds = [[Index::class, 'K__'], [UniqueConstraint::class, 'UK__']];

        foreach ($indexKinds as [$attribute, $prefix]) {
            foreach ($class->getAttributes($attribute) as $index) {
                $name = $index->getArguments()['name'] ?? null;

                if (!is_string($name) || !str_starts_with($name, $prefix)) {
                    $errors[] = $this->error(
                        'entity.indexName',
                        $classLine,
                        $short . ': #[' . substr($attribute, (int) strrpos($attribute, '\\') + 1) . '] needs name: \'' . $prefix . '<Table>__<Columns>\'.'
                    );
                }
            }
        }

        $table = $class->getAttributes(Table::class)[0] ?? null;

        if ($table !== null && (isset($table->getArguments()['indexes']) || isset($table->getArguments()['uniqueConstraints']))) {
            $errors[] = $this->error(
                'entity.indexName',
                $classLine,
                $short . ': #[Table(indexes:, uniqueConstraints:)] is deprecated and has no effect: use #[Index] / #[UniqueConstraint] attributes.'
            );
        }

        return $errors;
    }

    /**
     * @param ReflectionClass<covariant object> $class
     * @return list<IdentifierRuleError>
     */
    private function primaryKeyErrors(ReflectionClass $class, int $classLine) : array
    {
        foreach ($class->getProperties() as $property) {
            if ($property->getAttributes(Id::class) !== []) {
                return [];
            }
        }

        return [$this->error(
            'entity.withoutPrimaryKey',
            $classLine,
            $class->getShortName() . ' has no primary key: a property with #[Id] (a composite key has #[Id] on each of its properties).'
        )];
    }

    /**
     * @param array<string, Node\Expr> $assigned the properties the constructor assigns
     * @return list<IdentifierRuleError>
     */
    private function propertyErrors(ReflectionProperty $property, array $assigned) : array
    {
        $errors = [];
        $class = $property->getDeclaringClass();
        $where = $class->getShortName() . '::$' . $property->getName();
        $line = $this->propertyLine($property);

        if ($this->enabled('entity.propertyNotPublic') && !$property->isPublic()) {
            $errors[] = $this->error('entity.propertyNotPublic', $line, $where . ' is not public: an entity has public properties.');
        }

        if ($this->enabled('entity.nullableNotInitialised') && $property->hasType() && $property->getType()->allowsNull()
            && !$property->hasDefaultValue() && !$property->isPromoted() && !isset($assigned[$property->getName()])) {
            $errors[] = $this->error('entity.nullableNotInitialised', $line, $where . ' is nullable but the constructor does not assign it (= null).');
        }

        if ($this->enabled('entity.collectionNotInitialised') && ($property->getAttributes(OneToMany::class) !== [] || $property->getAttributes(
            ManyToMany::class
        ) !== [])) {
            $expression = $assigned[$property->getName()] ?? null;

            if (!$expression instanceof New_ || !$expression->class instanceof Node\Name || !str_ends_with($expression->class->toString(), 'ArrayCollection')) {
                $errors[] = $this->error('entity.collectionNotInitialised', $line, $where . ' is a collection: the constructor assigns new ArrayCollection().');
            }
        }

        if ($this->enabled('entity.eagerFetch')) {
            $associations = [ManyToOne::class, OneToOne::class, OneToMany::class, ManyToMany::class];

            foreach ($associations as $association) {
                foreach ($property->getAttributes($association) as $attribute) {
                    $fetch = $attribute->getArguments()['fetch'] ?? null;

                    if (is_string($fetch) && strtoupper($fetch) === 'EAGER') {
                        $errors[] = $this->error(
                            'entity.eagerFetch',
                            $line,
                            $where . ' is fetched EAGER: a hidden query; load the relation with addSelect + join.'
                        );
                    }
                }
            }
        }

        foreach ($property->getAttributes(Column::class) as $attribute) {
            $type = $attribute->getArguments()['type'] ?? null;

            if ($this->enabled('entity.nameNotExplicit') && !isset($attribute->getArguments()['name'])) {
                $errors[] = $this->error('entity.nameNotExplicit', $line, $where . ' has no #[Column(name: \'...\')]: the column name is written out.');
            }

            if ($this->enabled('entity.stringWithoutLength') && $type === Types::STRING && !isset($attribute->getArguments()['length'])) {
                $errors[] = $this->error('entity.stringWithoutLength', $line, $where . ' is a string column without length.');
            }

            if ($this->enabled('entity.indexName') && ($attribute->getArguments()['unique'] ?? false) === true) {
                $errors[] = $this->error(
                    'entity.indexName',
                    $line,
                    $where . ' uses unique: true (a generated UNIQ_ name): use #[UniqueConstraint(name: \'UK__...\')].'
                );
            }

            if ($this->enabled('entity.dateTimeWithoutZone') && is_string($type) && in_array($type, self::DateTimeWithoutZone, true)) {
                $errors[] = $this->error(
                    'entity.dateTimeWithoutZone',
                    $line,
                    $where . ' is a time without a zone (' . $type . '): use Types::DATETIMETZ_IMMUTABLE (timestamptz).'
                );
            }

            if ($this->enabled('entity.columnWithoutComment') && !$this->hasComment($attribute)) {
                $errors[] = $this->error(
                    'entity.columnWithoutComment',
                    $line,
                    $where . ' has no column comment: #[Column(..., options: [\'comment\' => \'...\'])].'
                );
            }
        }

        foreach ($property->getAttributes(JoinColumn::class) as $joinColumn) {
            if ($this->enabled('entity.nameNotExplicit') && !isset($joinColumn->getArguments()['name'])) {
                $errors[] = $this->error('entity.nameNotExplicit', $line, $where . ' has no #[JoinColumn(name: \'...\')]: the column name is written out.');
            }

            if ($this->enabled('entity.indexName') && ($joinColumn->getArguments()['unique'] ?? false) === true) {
                $errors[] = $this->error(
                    'entity.indexName',
                    $line,
                    $where . ' uses unique: true (a generated UNIQ_ name): use #[UniqueConstraint(name: \'UK__...\')].'
                );
            }
        }

        if ($this->enabled('entity.columnWithoutComment')) {
            $joinColumns = $property->getAttributes(JoinColumn::class);
            $owning = $property->getAttributes(ManyToOne::class) !== [] || $this->isOwningOneToOne($property);

            if ($owning && $joinColumns === []) {
                $errors[] = $this->error(
                    'entity.columnWithoutComment',
                    $line,
                    $where . ' is an owning association without #[JoinColumn(..., options: [\'comment\' => \'...\'])].'
                );
            }

            foreach ($joinColumns as $joinColumn) {
                if (!$this->hasComment($joinColumn)) {
                    $errors[] = $this->error(
                        'entity.columnWithoutComment',
                        $line,
                        $where . ' has a join column without a comment: #[JoinColumn(..., options: [\'comment\' => \'...\'])].'
                    );
                }
            }
        }

        return $errors;
    }

    /**
     * @return array<string, Node\Expr> property name => the (last) expression the constructor assigns to `$this->name`
     */
    private function constructorAssignments(Node\Stmt\ClassLike $class) : array
    {
        $constructor = $class->getMethod('__construct');
        $statements = [];

        if ($constructor !== null) {
            $statements = $constructor->stmts ?? [];
        }

        $assigned = [];

        foreach (new NodeFinder()->findInstanceOf($statements, Assign::class) as $assign) {
            if ($assign->var instanceof PropertyFetch
                && $assign->var->var instanceof Variable
                && $assign->var->var->name === 'this'
                && $assign->var->name instanceof Node\Identifier) {
                $assigned[$assign->var->name->toString()] = $assign->expr;
            }
        }

        return $assigned;
    }

    private function isOwningOneToOne(ReflectionProperty $property) : bool
    {
        return array_any(
            $property->getAttributes(OneToOne::class),
            fn (\ReflectionAttribute $attribute) : bool => !isset($attribute->getArguments()['mappedBy'])
        );
    }

    /**
     * @param ReflectionAttribute<object> $attribute
     */
    private function hasComment(ReflectionAttribute $attribute) : bool
    {
        $options = $attribute->getArguments()['options'] ?? null;
        $comment = is_array($options) ? ($options['comment'] ?? null) : null;

        return is_string($comment) && trim($comment) !== '';
    }

    private function enabled(string $check) : bool
    {
        return in_array($check, $this->checks, true);
    }

    private function propertyLine(ReflectionProperty $property) : int
    {
        $class = $property->getDeclaringClass();
        $file = $class->getFileName();

        if ($file === false) {
            return 1;
        }

        $lines = file($file);

        if ($lines === false) {
            return (int) $class->getStartLine();
        }

        foreach ($lines as $index => $line) {
            if (preg_match('~\$' . preg_quote($property->getName(), '~') . '\b(?!\()~', $line) === 1 && $index + 1 >= (int) $class->getStartLine()) {
                return $index + 1;
            }
        }

        return (int) $class->getStartLine();
    }

    private function error(string $identifier, int $line, string $message) : IdentifierRuleError
    {
        return RuleErrorBuilder::message($message)
            ->identifier($identifier)
            ->line($line)
            ->build();
    }
}
