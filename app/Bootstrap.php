<?php declare(strict_types=1);

namespace App;

use Contributte\Console\Application as ConsoleApplication;
use Nette\Application\Application as WebApplication;
use Nette\Bootstrap\Configurator;
use Nette\Utils\FileSystem;
use Tracy\Debugger;

final readonly class Bootstrap
{
    /** Written at build time by .docker/web/prod.Dockerfile, exists only inside the production image. */
    public const string PRODUCTION_MARKER = '/.docker-production-build';

    /**
     * Never shown nor logged by Tracy under these names, also a parameter of a URL (exact names only): the list common to the projects
     * and the names of this application. A secret header needs the name of $_SERVER too (`http_x_api_token`); Authorization and Cookie
     * are hidden by Tracy itself (Regression/Mail/SecretOfUrlStaysOutOfTheLogCest).
     */
    public const array HIDDEN_KEYS = [
        'password',
        'pass',
        'key',
        'forgetKey',
        'apiKey',
        'apiToken',
        'token',
        'secret',
        'x-api-token',
        'http_x_api_token',
        'authcode',
        'PHPSESSID',
        'passwordFingerprint',
        'password2',
        'currentPassword',
        'activationKey',
        'cancelToken',
        'autoLogin',
    ];

    public function __construct(private string $productionMarker = self::PRODUCTION_MARKER)
    {
    }

    /**
     * True only inside the ghcr.io production image (.docker/web/prod.Dockerfile writes this
     * marker file at build time). Deliberately not based on IP/hostname: REMOTE_ADDR as seen
     * through Docker's port mapping is not reliably 127.0.0.1, so the previous IP+cookie based
     * detection left debug mode (and Tracy) permanently forced on for every visitor everywhere,
     * including production - see the removed unconditional setDebugMode(true) below.
     */
    public function isProduction() : bool
    {
        return file_exists($this->productionMarker);
    }

    /**
     * The test database (config/env/testDatabase.neon) instead of the dev one: by the variable APP_TEST_DB=1 of the environment only
     * (the console of `make test-database`, the web server of the service web-project-web-test), NEVER by anything a visitor sends
     * (the Host header was used until 2026-12-23). Never in production.
     */
    public function isTestDatabase() : bool
    {
        if ($this->isProduction()) {
            return false;
        }

        return getenv('APP_TEST_DB') === '1';
    }

    /**
     * EVERY path of the application is set here, configs and classes only name the parameter. The test container takes the same
     * ones (tests/Support/Helper/BootstrapParameters), with the temp directory of its suite.
     *
     * @param string $tempDir the temp directory of the context, `%tempDir%` of the container
     * @return array<string, string>
     */
    public function parameters(string $tempDir) : array
    {
        $rootDir = dirname(__DIR__);
        $appDir = $rootDir . '/app';
        $wwwDir = $rootDir . '/www';
        $cacheDir = $tempDir . '/cache';
        $webUserDir = $appDir . '/UI/Web/User';

        return [
            'rootDir' => $rootDir,
            'appDir' => $appDir,
            'binDir' => $rootDir . '/bin',
            'configDir' => $rootDir . '/config',
            'wwwDir' => $wwwDir,
            'assetsDir' => $wwwDir . '/assets',
            'cacheDir' => $cacheDir,
            // dev: FileMailer writes the mails here instead of sending them
            'mailDir' => $tempDir . '/mails',
            // the locks of the running jobs of the scheduler
            'schedulerDir' => $tempDir . '/scheduler',
            'migrationsDir' => $appDir . '/Database/Migrations',
            'fixturesDir' => $appDir . '/Database/Fixtures',
            'entityDir' => $appDir . '/Model/Entity',
            'registrationMailDir' => $webUserDir . '/Registration/Mailing',
            'changeEmailMailDir' => $webUserDir . '/ChangeEmail/Mailing',
            'changePasswordMailDir' => $webUserDir . '/ChangePassword/Mailing',
            'forgetPasswordMailDir' => $webUserDir . '/ForgetPassword/Request/Mailing',
        ];
    }

    public function boot(string $context) : Configurator
    {
        $rootDir = dirname(__DIR__);
        $configDir = $rootDir . '/config';
        $logDir = $rootDir . '/log/' . $context;
        // its own temp (cache, sessions, mails): nothing read from one database is served for the other one
        $testDatabase = $this->isTestDatabase();
        $tempDir = $rootDir . '/temp/' . $context . ($testDatabase ? '-test' : '');

        // a context creates its directories itself (latte-lint, PHPStan: neither make nor CI knows them)
        FileSystem::createDir($logDir);
        FileSystem::createDir($tempDir);

        $configurator = new Configurator();

        $configurator->addStaticParameters($this->parameters($tempDir) + ['logDir' => $logDir]);

        // as the skeletons of Contributte (setEnvDebugMode() of contributte/bootstrap 0.7 does not fit nette/bootstrap 3.3: it lacks the
        // parameter baseUrl): debug only when NETTE_DEBUG=1 asks for it (the development containers of docker-compose.yml), off by default;
        // ours: the marker of the production image forbids it even when the variable is set by mistake
        $configurator->setDebugMode(!$this->isProduction() && getenv('NETTE_DEBUG') === '1');

        $configurator->enableTracy($logDir);
        // here and not in a neon file: those are read when the container is made, and what fails before that is logged too
        // (Regression/Mail/SecretOfUrlStaysOutOfTheLogCest)
        array_push(Debugger::$keysToHide, ...self::HIDDEN_KEYS);
        array_push(Debugger::getBlueScreen()->keysToHide, ...self::HIDDEN_KEYS);
        // the arguments of a failed call go into the report of the exception, and with them the token of a link, the body of a mail or a
        // password (Regression/Mail/TokenOfFailedMailStaysOutOfTheLogCest). Tracy switches them on in enable(), so php.ini cannot do
        // this: it has to be said here, after it. A development container keeps them.
        if (!$configurator->isDebugMode()) {
            ini_set('zend.exception_ignore_args', '1');
        }

        $configurator->setTempDirectory($tempDir);

        $configurator->createRobotLoader()
            ->addDirectory(__DIR__)
            ->register();

        $configurator->addConfig($configDir . '/common.neon');
        $configurator->addConfig($configDir . '/services.neon');

        // the environment is chosen by the debug mode only, never by what the client sends (the request URI chose env/test.neon until 2026-12-23)
        if ($configurator->isDebugMode()) {
            $configurator->addConfig($configDir . '/env/dev.neon');
        } else {
            $configurator->addConfig($configDir . '/env/prod.neon');
        }

        if ($testDatabase) {
            $configurator->addConfig($configDir . '/env/testDatabase.neon');
        }

        return $configurator;
    }

    public function runWebApplication() : void
    {
        $container = $this->boot('web')->createContainer();
        $application = $container->getByType(WebApplication::class);

        $application->run();
    }

    public function runConsoleApplication() : void
    {
        $this->boot('console')
            ->createContainer()
            ->getByType(ConsoleApplication::class)
            ->run();
    }
}
