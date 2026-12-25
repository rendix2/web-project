<?php declare(strict_types=1);

namespace App\Database;

/**
 * A limit of attempts is "count, then write": two requests at the same moment both count four and both write the fifth
 * (Concurrency/AttemptLimitCest). The count and the write run here, one request at a time per key, under an advisory lock of
 * PostgreSQL held to the end of the transaction. There is no row to lock (the attempt does not exist yet), and neither Nette nor
 * Doctrine has such a lock: this is the ONE place with hand-written SQL (phpstan.disallowed.neon, decided 2026-12-25).
 * Keep the work inside short: no HTTP, no mail.
 */
final readonly class AttemptLock
{
    public function __construct(
        private EntityManagerDecorator $em,
    )
    {
    }

    /**
     * @template T
     * @param list<string> $keys what is counted (`login:ip:...`); taken in one order, so two requests cannot wait for each other
     * @param callable(): T $countAndWrite
     * @return T
     */
    public function synchronized(array $keys, callable $countAndWrite) : mixed
    {
        sort($keys);

        return $this->em
            ->wrapInTransaction(
                function () use ($keys, $countAndWrite) : mixed {
                    foreach ($keys as $key) {
                        $this->em
                            ->getConnection()
                            ->executeStatement('SELECT pg_advisory_xact_lock(hashtext(?))', [$key]);
                    }

                    return $countAndWrite();
                }
            );
    }
}
