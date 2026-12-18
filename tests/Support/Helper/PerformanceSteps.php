<?php declare(strict_types=1);

namespace Tests\Support\Helper;

use Codeception\Module;
use Contributte\Codeception\Module\NetteDIModule;
use Tests\Support\Doctrine\QueryLog;

/**
 * The step of the Performance suite: how many SQL statements an action ran (the DBAL logging middleware of the test container,
 * config/codeception/common.neon). The number of statements is deterministic, a time is not: that is what the suite asserts.
 */
class PerformanceSteps extends Module
{
    /**
     * The SQL statements the action ran, in order.
     *
     * @param callable(): mixed $action
     * @return list<string>
     */
    public function queriesOf(callable $action) : array
    {
        $di = $this->getModule(NetteDIModule::class);
        assert($di instanceof NetteDIModule);
        $log = $di->grabService(QueryLog::class);
        assert($log instanceof QueryLog);

        $log->reset();
        $action();
        $statements = $log->statements();
        $log->reset();

        return $statements;
    }
}
