<?php declare(strict_types=1);

namespace Tests\Unit;

use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use Nette\Utils\Strings;
use PhpParser\Node;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use Tests\Support\UnitTester;

/**
 * From alfred. A password or a token that is an argument of a method lands in the stack trace of an exception, in the
 * Tracy bluescreen and in the log: `#[\SensitiveParameter]` (PHP 8.2) replaces it there by `SensitiveParameterValue`.
 * A value object that holds a typed password (the value classes of the forms) hides it from `var_dump()` / `print_r()` /
 * `dump()` by `__debugInfo()`. Entities are exempt: they hold the HASH of a password, which is not a secret to print.
 *
 * Which parameter is a secret: its name says `password`, `passwd`, `token`, `secret`, is the `$plain` of a password or ends in `Key` of a link
 * (`activationKey`, `forgetKey`, ...), and the plain `$key` of the methods that take the secret of a link. A `$key` that is
 * a translation key or a setting name is listed in KEY_IS_NOT_A_SECRET with the reason.
 */
class SecretsAreHiddenInTracesCest
{
    private const string SECRET_NAME = '~password|passwd|token|secret|^plain$|^(activation|forget|cancel|confirm|link|api)key$~i';

    /** the plain `$key` of these methods is NOT a secret (method => what it is) */
    private const array KEY_IS_NOT_A_SECRET = [
        'flash' => 'the translation key of a flash message',
        'done' => 'the translation key of a flash message',
        'setting' => 'the name of a setting of the console command',
        'assertRowAllowed' => 'the name of a column of a grid',
    ];

    /** a property named like a secret that holds none (path => why) */
    private const array PROPERTY_IS_NOT_A_SECRET = [
        'Core/MailTemplateDirectories.php' => 'directories of the mail templates (forgetPassword, changePassword)',
    ];

    public function everySecretParameterIsSensitive(UnitTester $I) : void
    {
        $violations = [];

        foreach ($this->files() as $path => $statements) {
            if (isset(self::PROPERTY_IS_NOT_A_SECRET[$path])) {
                continue;
            }

            foreach ((new NodeFinder())->findInstanceOf($statements, Node\FunctionLike::class) as $function) {
                foreach ($function->getParams() as $param) {
                    if ($this->isSecret($param, $function) && !$this->isSensitive($param)) {
                        $violations[] = $path . ':' . $param->getStartLine() . ' $' . $this->name($param);
                    }
                }
            }
        }

        $I->assertSame([], $violations, 'A parameter that holds a secret needs #[\SensitiveParameter].');
    }

    public function everyValueObjectWithPasswordHidesItFromDumps(UnitTester $I) : void
    {
        $violations = [];

        foreach ($this->files() as $path => $statements) {
            if (str_starts_with($path, 'Model/Entity/') || isset(self::PROPERTY_IS_NOT_A_SECRET[$path])) {
                continue;
            }

            foreach ((new NodeFinder())->findInstanceOf($statements, Class_::class) as $class) {
                if ($this->hasSecretProperty($class) && $class->getMethod('__debugInfo') === null) {
                    $violations[] = $path . ' ' . ($class->name === null ? '' : $class->name->toString());
                }
            }
        }

        $I->assertSame([], $violations, 'A class with a password / token property needs __debugInfo() that hides it.');
    }

    /**
     * @return array<string, list<Node\Stmt>> the parsed files of app/ by path below app/
     */
    private function files() : array
    {
        $parser = (new ParserFactory())->createForNewestSupportedVersion();
        $app = dirname(__DIR__, 2) . '/app';
        $files = [];

        foreach (Finder::findFiles('*.php')->exclude('Migrations', 'Fixtures', 'PHPStan')->from($app) as $file) {
            $path = substr($file->getPathname(), strlen($app) + 1);
            $files[$path] = array_values($parser->parse(FileSystem::read($file->getPathname())) ?? []);
        }

        return $files;
    }

    private function isSecret(Param $param, Node\FunctionLike $function) : bool
    {
        if (!$this->isPlainText($param)) {
            return false;
        }

        $name = $this->name($param);

        if (Strings::match($name, self::SECRET_NAME) !== null) {
            return true;
        }

        $method = $function instanceof ClassMethod ? $function->name->toString() : '';

        return $name === 'key' && !isset(self::KEY_IS_NOT_A_SECRET[$method]) && $this->isLinkSecretHolder($function);
    }

    /** the plain `$key` is a link secret in the action of a presenter and in a facade / service that takes it from the link */
    private function isLinkSecretHolder(Node\FunctionLike $function) : bool
    {
        if ($function instanceof Closure || $function instanceof Function_) {
            return false;
        }

        return $function instanceof ClassMethod
            && (str_starts_with($function->name->toString(), 'action') || count($function->getParams()) > 1);
    }

    /** a secret is text: a service or an entity named `$passwords` is not one */
    private function isPlainText(Param $param) : bool
    {
        return $this->isTextType($param->type);
    }

    private function isTextType(Node\ComplexType|Node\Identifier|Node\Name|null $declared) : bool
    {
        $type = $declared instanceof Node\NullableType ? $declared->type : $declared;

        if ($type instanceof Node\UnionType) {
            // `string|int $password` is text as well as `string $password`
            foreach ($type->types as $part) {
                if ($this->isTextType($part)) {
                    return true;
                }
            }

            return false;
        }

        return $type === null || ($type instanceof Node\Identifier && in_array($type->toLowerString(), ['string', 'mixed'], true));
    }

    private function isSensitive(Param $param) : bool
    {
        foreach ($param->attrGroups as $group) {
            foreach ($group->attrs as $attribute) {
                if (ltrim($attribute->name->toString(), '\\') === 'SensitiveParameter') {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * A declared property and a promoted parameter of the constructor (which is no `Stmt\Property` in the syntax tree).
     */
    private function hasSecretProperty(Class_ $class) : bool
    {
        foreach ($class->getProperties() as $property) {
            foreach ($property->props as $item) {
                if ($this->isSecretPropertyName($item->name->toString(), $property->type)) {
                    return true;
                }
            }
        }

        $constructor = $class->getMethod('__construct');

        if ($constructor === null) {
            return false;
        }

        return array_any(
            $constructor->params,
            fn (Param $param) : bool => $param->isPromoted() && $this->isSecretPropertyName($this->name($param), $param->type),
        );
    }

    private function isSecretPropertyName(string $name, Node\ComplexType|Node\Identifier|Node\Name|null $type) : bool
    {
        return $this->isTextType($type) && Strings::match($name, self::SECRET_NAME) !== null;
    }

    private function name(Param $param) : string
    {
        return $param->var instanceof Node\Expr\Variable && is_string($param->var->name) ? $param->var->name : '';
    }
}
