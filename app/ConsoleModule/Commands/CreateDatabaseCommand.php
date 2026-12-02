<?php declare(strict_types=1);

namespace App\ConsoleModule\Commands;

use PDO;
use PDOException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'database:create',
    description: 'Create database',
)]
class CreateDatabaseCommand extends Command
{
    /**
     * @param array<mixed> $database `%database.default%` (ServicesExtension): the parameters are not exported to the container
     */
    public function __construct(
        private readonly array $database,
    )
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output) : int
    {
        $host = $this->setting('host');
        $user = $this->setting('username');
        $password = $this->setting('password');
        $database = $this->setting('database');
        $dsn = $this->setting('dsn');
        $charset = $this->setting('charset');

        try {
            $pdo = new PDO($dsn, $user, $password);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

            $pdo = new PDO('pgsql:host=' . $host . ';dbname=postgres', $user, $password);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

            $stmt = $pdo->prepare('SELECT 1 FROM pg_database WHERE datname = ?');
            $stmt->execute([$database]);
            $exists = $stmt->fetchColumn();

            if ($exists === false) {
                $pdo->exec('CREATE DATABASE "' . $database . '" WITH ENCODING ' . ($charset === 'utf8mb4' ? "'UTF8'" : "'" . $charset . "'") . ';');
                $output->writeln('Database "' . $database . '" created.');
            } else {
                $output->writeln('Database "' . $database . '" already exists.');
            }

            $output->writeln('Database "' . $database . '" created (if it did not exist).');

            return 0;
        } catch (PDOException $e) {
            $output->writeln('Error: Could not connect to database: ' . $e->getMessage() . "\n");

            return 1;
        }
    }

    private function setting(string $key) : string
    {
        $value = $this->database[$key] ?? '';

        return is_scalar($value) ? (string) $value : '';
    }
}
