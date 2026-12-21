<?php declare(strict_types=1);

namespace Tests\Support\Concurrency;

use PDO;

/**
 * A plain PDO connection to the database of the test (the parameters of the connection of its container): the test keeps a lock
 * on a row with it and asks pg_stat_activity who waits. It is not the connection of the application, so what it holds is held
 * by "another process", exactly like a second request would.
 */
final class DatabaseConnection
{
    /**
     * @param array<mixed> $parameters `Connection::getParams()` of the container of the test
     */
    public function __construct(private readonly array $parameters)
    {
    }

    public function open() : PDO
    {
        $name = $this->text('dbname');

        // the same refusal as bin/create-test-database.php: a lock is taken on rows, never on a database of somebody else
        if (!str_ends_with($name, '_test')) {
            throw new \RuntimeException('Refusing: the database "' . $name . '" is not a test database.');
        }

        return new PDO(
            'pgsql:host=' . $this->text('host') . ';port=' . $this->text('port') . ';dbname=' . $name . ';application_name=wp-conc-test',
            $this->text('user'),
            $this->text('password'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
    }

    private function text(string $key) : string
    {
        $value = $this->parameters[$key] ?? '';

        return is_scalar($value) ? (string) $value : '';
    }
}
