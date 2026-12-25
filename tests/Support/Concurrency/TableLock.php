<?php declare(strict_types=1);

namespace Tests\Support\Concurrency;

use PDO;

/**
 * Holds back every INSERT into a table (SHARE mode: reads go on) until release(): a worker that checked a limit stops before it
 * writes its attempt, exactly where the race lives.
 */
final class TableLock
{
    private readonly PDO $connection;

    private bool $released;

    /**
     * @param string $table the real name of the table (from the metadata of the entity, never typed by a test)
     */
    public function __construct(PDO $connection, string $table)
    {
        $this->connection = $connection;
        $this->released = false;

        $this->connection->beginTransaction();
        $this->connection->exec('LOCK TABLE "' . $table . '" IN SHARE MODE');
    }

    public function release() : void
    {
        if ($this->released) {
            return;
        }

        $this->released = true;
        $this->connection->rollBack();
    }
}
