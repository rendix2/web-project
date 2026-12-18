<?php declare(strict_types=1);

namespace Tests\Support\Doctrine;

use Psr\Log\AbstractLogger;
use Stringable;

/**
 * The SQL statements the database connection of the test container ran (the PSR-3 logger of the DBAL logging middleware, registered
 * in config/codeception/common.neon): the Performance suite counts them per request. Transactions and connecting are not statements.
 */
class QueryLog extends AbstractLogger
{
    /** @var list<string> */
    private array $statements;

    public function __construct()
    {
        $this->statements = [];
    }

    /**
     * @param array<mixed> $context
     */
    public function log(mixed $level, string|Stringable $message, array $context = []) : void
    {
        $sql = $context['sql'] ?? null;

        if (is_string($sql) && str_starts_with((string) $message, 'Executing')) {
            $this->statements[] = $sql;
        }
    }

    public function reset() : void
    {
        $this->statements = [];
    }

    /**
     * @return list<string>
     */
    public function statements() : array
    {
        return $this->statements;
    }
}
