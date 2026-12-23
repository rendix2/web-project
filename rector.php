<?php declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\Concat\RemoveConcatAutocastRector;
use Rector\Php74\Rector\Property\RestoreDefaultNullToNullableTypePropertyRector;

// `make rector` shows what it would change (dry run), `make rector-fix` changes it; then `make cs-fix`, PHPStan and the tests
return RectorConfig::configure()
    ->withPaths([__DIR__ . '/app', __DIR__ . '/tests'])
    // migrations are history, the actors are generated
    ->withSkip([
        __DIR__ . '/app/Database/Migrations',
        __DIR__ . '/tests/Support/_generated',
        __DIR__ . '/tests/_output',
        // fixtures of the tests of our PHPStan rules: they break the rules on purpose (a switch, a nested ternary ...); rector rewrote them
        // in family-tree and alfred, and the test of the rule then watched nothing
        __DIR__ . '/tests/Support/Data',
        __DIR__ . '/tests/Unit/PHPStan/data',
        // properties are initialised in the constructor, never at the declaration (AGENTS.md)
        RestoreDefaultNullToNullableTypePropertyRector::class,
        // `'a' . (string) $nullable` -> `'a' . $nullable`: shipmonk forbidNullInBinaryOperations needs the cast (or `?? ''`) where the value can be null
        RemoveConcatAutocastRector::class,
    ])
    ->withCache(__DIR__ . '/temp/rector')
    // the version of PHP of composer.json
    ->withPhpSets()
    ->withPreparedSets(deadCode: true, typeDeclarations: true);
