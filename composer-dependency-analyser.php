<?php declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

// `make deps` (composer-dependency-analyser): a used class of a package missing in composer.json, a package of require-dev used
// by the production code, a package nobody uses.
$configuration = (new Configuration())
    // the tests and the PHPStan extensions are development code: they may use require-dev
    ->addPathToScan(__DIR__ . '/tests', true)
    ->addPathToScan(__DIR__ . '/app/PHPStan', true)
    ->addPathToScan(__DIR__ . '/app/Database/Fixtures', true)
    ->addPathToScan(__DIR__ . '/bin', false)
    ->addPathToScan(__DIR__ . '/config', false)
    // the support classes of the tests (Tests\Support\...) are loaded by Codeception itself, not by the composer autoloader
    ->ignoreUnknownClassesRegex('~^Tests\\\\~')
    // a test may use what Codeception brings (phpunit, webdriver, psr/*, ...): the versions are Codeception's business
    ->ignoreErrorsOnPath(__DIR__ . '/tests', [ErrorType::SHADOW_DEPENDENCY])
    // the script of `make infection` is a development tool (it reads the JUnit XML of Codeception with DOM)
    ->ignoreErrorsOnPath(__DIR__ . '/bin/infection-junit.php', [ErrorType::SHADOW_DEPENDENCY])
    // ext-iconv stays required: Nette (mail headers, Strings) uses it at runtime, no `use` names it; the tests read the headers of
    // a sent mail with it (Helper\AppSteps), which is why it also looks like a dev-only dependency
    ->ignoreErrorsOnExtensions(['ext-iconv'], [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])
    // ext-tokenizer stays required: nette/robot-loader reads the classes of app/ with it at runtime, no `use` names it; only a test names
    // it (MigrationsUseTheSchemaApiCest reads the source of the migrations), so it also looks like a dev-only dependency
    ->ignoreErrorsOnExtensions(['ext-tokenizer'], [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])
    // ext-mbstring stays required: Strings::lower() / substring() of nette/utils need it at runtime and nette/utils only suggests it;
    // the application names no `mb_*` itself (phpstan.disallowed.neon), only the tests do
    ->ignoreErrorsOnExtensions(['ext-mbstring'], [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])
    // the cache and the sessions are Redis through config (config/ext/redis.neon: RedisStorage of nette/caching, config/common.neon:
    // `saveHandler: redis`), the Doctrine caches are `Symfony\Component\Cache\Adapter\*` of config/ext/nettrine.neon: no PHP code of app/ names them
    ->ignoreErrorsOnExtensions(['ext-redis'], [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])
    ->ignoreErrorsOnPackages(['nette/caching', 'symfony/cache'], [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])

    // the extensions of these packages are registered in config/*.neon (config/common.neon, config/ext/*.neon), no PHP code names
    // them, and the extensions / PHP extensions below are loaded by the runtime, not by a `use`
    ->ignoreErrorsOnPackages([
        'contributte/console-extra',
        'contributte/mail',
        'nette/assets',
        'nette/mail',
        'nettrine/dbal',
        'nettrine/extensions-beberlei',
        'nettrine/migrations',
        'nettrine/orm',
    ], [ErrorType::UNUSED_DEPENDENCY])
    ->ignoreErrorsOnExtensions([
        'ext-curl',
        'ext-fileinfo',
        'ext-pdo_pgsql',
        'ext-pdo_sqlite',
        'ext-session',
        'ext-simplexml',
    ], [ErrorType::UNUSED_DEPENDENCY])

    // used directly, required by composer.json only through the packages of nettrine / contributte / nette, which set the
    // versions (the lower bounds of composer.json are aligned with alfred and family-tree, so they are not repeated here)
    ->ignoreErrorsOnPackages([
        'codeception/codeception',
        'doctrine/collections',
        'doctrine/data-fixtures',
        'doctrine/dbal',
        'doctrine/migrations',
        'doctrine/orm',
        'doctrine/persistence',
        'guzzlehttp/guzzle',
        'nette/php-generator',
        'nette/routing',
        'symfony/console',
        'symfony/translation-contracts',
    ], [ErrorType::SHADOW_DEPENDENCY])
    ->ignoreErrorsOnExtension('ext-filter', [ErrorType::SHADOW_DEPENDENCY])
    // RobotLoader is started by Nette\Bootstrap\Configurator (config, not a `use`), nettrine/fixtures is the console command
    // `doctrine:fixtures:load` that `make db` runs: both stay in `require` (a decision of the project, not of the analyser)
    ->ignoreErrorsOnPackages([
        'nette/robot-loader',
        'nettrine/fixtures',
    ], [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV]);

// generated / git-ignored directories exist only after a test run or `codecept build`; a clean checkout (CI) has neither
$generated = [
    __DIR__ . '/tests/_output',
    __DIR__ . '/tests/Support/_generated',
];

foreach ($generated as $directory) {
    if (is_dir($directory)) {
        $configuration->addPathToExclude($directory);
    }
}

return $configuration;
