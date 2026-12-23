<?php declare(strict_types=1);

namespace Tests\Support\Concurrency;

use PDO;

/**
 * `SELECT ... FOR UPDATE` of ONE row in a transaction of its own, held until release(). A worker that has to write that row waits,
 * so the test decides when a process may go on: the process is stopped exactly BETWEEN its check and its write, which is where a
 * race lives - without a sleep and without luck.
 */
final class RowLock
{
    private readonly PDO $connection;

    private bool $released;

    /**
     * @param string $table the real name of the table (from the metadata of the entity, never typed by a test)
     */
    public function __construct(PDO $connection, string $table, int $id)
    {
        $this->connection = $connection;
        $this->released = false;

        $this->connection->beginTransaction();
        $statement = $this->connection->prepare('SELECT id FROM "' . $table . '" WHERE id = :id FOR UPDATE');
        $statement->execute(['id' => $id]);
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
