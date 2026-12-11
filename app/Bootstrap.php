<?php declare(strict_types=1);

namespace App;

use Contributte\Console\Application as ConsoleApplication;
use Nette\Application\Application as WebApplication;
use Nette\Bootstrap\Configurator;
use Nette\Utils\FileSystem;

final readonly class Bootstrap
{
    /** Written at build time by .docker/web/prod.Dockerfile, exists only inside the production image. */
    public const string PRODUCTION_MARKER = '/.docker-production-build';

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
     * The test database (config/env/testDatabase.neon) instead of the dev one: the console with WP_TEST_DB=1, the web application
     * asked under the host name of the Functional / Acceptance tests (web-project-web exists only inside the docker network).
     * Never in production.
     */
    public function isTestDatabase() : bool
    {
        if ($this->isProduction()) {
            return false;
        }

        return getenv('WP_TEST_DB') === '1' || filter_input(INPUT_SERVER, 'HTTP_HOST') === 'web-project-web';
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

        $configurator->setDebugMode(!$this->isProduction());

        $configurator->enableTracy($logDir);
        $configurator->setTempDirectory($tempDir);

        $configurator->createRobotLoader()
            ->addDirectory(__DIR__)
            ->register();

        $configurator->addConfig($configDir . '/common.neon');
        $configurator->addConfig($configDir . '/services.neon');

        $requestUri = filter_input(INPUT_SERVER, 'REQUEST_URI');

        if ($configurator->isDebugMode()) {
            $configurator->addConfig($configDir . '/env/dev.neon');
        } elseif (str_starts_with(is_string($requestUri) ? $requestUri : '', 'https://test.')) {
            $configurator->addConfig($configDir . '/env/test.neon');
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
