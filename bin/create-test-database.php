<?php declare(strict_types=1);

// Drops, creates, migrates and fills the database of the tests (config/env/testDatabase.neon). Run as `make test-database`.
// It refuses to do anything unless the name of the configured database ends with "_test": the database is dropped.

use App\Bootstrap;
use Contributte\Console\Application;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Input\ArrayInput;

require __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../app/Bootstrap.php';

$bootstrap = new Bootstrap();

if (!$bootstrap->isTestDatabase()) {
    fwrite(STDERR, "Run with APP_TEST_DB=1 (make test-database), never in production.\n");
    exit(1);
}

$container = $bootstrap->boot('console')->createContainer();
// the parameters of the container are not exported (config/common.neon), the connection knows them; it is not open yet
$parameters = $container->getByType(Connection::class)->getParams();
$name = (string) ($parameters['dbname'] ?? '');

if (!str_ends_with($name, '_test')) {
    fwrite(STDERR, 'Refusing: the database "' . $name . "\" is not a test database.\n");
    exit(1);
}

$server = new PDO(
    'pgsql:host=' . $parameters['host'] . ';port=' . $parameters['port'] . ';dbname=postgres',
    $parameters['user'],
    $parameters['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
);
$server->exec('DROP DATABASE IF EXISTS "' . $name . '" WITH (FORCE)');
$server->exec('CREATE DATABASE "' . $name . '"');

// the connection the commands will use must be the test database too
$connected = $container->getByType(Connection::class)->fetchOne('SELECT current_database()');

if ($connected !== $name) {
    fwrite(STDERR, 'Refusing: connected to "' . $connected . "\".\n");
    exit(1);
}

$application = $container->getByType(Application::class);
$application->setAutoExit(false);

foreach (['migrations:migrate', 'doctrine:fixtures:load'] as $command) {
    $input = new ArrayInput(['command' => $command]);
    $input->setInteractive(false);

    if ($application->run($input) !== 0) {
        exit(1);
    }
}

echo 'Test database "' . $name . "\" is ready.\n";
