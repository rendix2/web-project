<?php declare(strict_types=1);

namespace App\UI\Grid;

use Contributte\Datagrid\DataSource\DoctrineDataSource;
use Contributte\Datagrid\DataSource\IDataSource;
use Contributte\Datagrid\Utils\Sorting;
use Doctrine\ORM\Query\Expr\OrderBy;

/**
 * Every sort of a grid ends with the primary key (decided by the user 2026-12-23): rows with the same value in the sorted column have no
 * defined order in PostgreSQL, so the pages of a grid were not stable (a row on two pages or on none, a row moved after an update).
 *
 * Looked up in Contributte datagrid 2026-12-23 and not enough: `setDefaultSort()` acts only while the user sorts nothing, a sort callback
 * is per column, and `onAfterPaginated` is not called for a grid without a paginator ("all" rows per page).
 *
 * A grouped query is left as it is: PostgreSQL refuses to order by a key that is neither grouped nor aggregated.
 */
class TieBreakingDoctrineDataSource extends DoctrineDataSource
{
    public function sort(Sorting $sorting) : IDataSource
    {
        parent::sort($sorting);

        $this->addTieBreaker();

        return $this;
    }

    private function addTieBreaker() : void
    {
        $queryBuilder = $this->getDataSource();
        $aliases = $queryBuilder->getRootAliases();
        $groupBy = $queryBuilder->getDQLPart('groupBy');

        if ($aliases === [] || $groupBy !== []) {
            return;
        }

        $column = $aliases[0] . '.' . $this->primaryKey;
        $orders = $queryBuilder->getDQLPart('orderBy');

        if (is_array($orders)) {
            foreach ($orders as $order) {
                if ($order instanceof OrderBy && str_contains((string) $order, $column . ' ')) {
                    return;
                }
            }
        }

        $queryBuilder->addOrderBy($column, 'ASC');
    }
}
