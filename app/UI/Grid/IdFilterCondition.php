<?php declare(strict_types=1);

namespace App\UI\Grid;

use Doctrine\ORM\QueryBuilder;
use Nette\Utils\Strings;

/**
 * The condition of an ID column filter: `->setFilterText()->setCondition(new IdFilterCondition('_user.id'))`. The filter is a
 * text input, the column an integer: the datagrid's own text filter ran `LOWER(_user.id) LIKE '%abc%'` on it (PostgreSQL:
 * no lower(bigint), a 500 swallowed by the grid). Now anything but a whole number matches nothing and a number is compared exactly.
 */
final readonly class IdFilterCondition
{
    /** a BIGINT holds at most 19 digits, 18 can never overflow */
    private const string PATTERN = '/^[0-9]{1,18}$/';

    public function __construct(
        private string $field,
    )
    {
    }

    public function __invoke(QueryBuilder $queryBuilder, mixed $value) : void
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        if (Strings::match($value, self::PATTERN) === null) {
            $queryBuilder->andWhere('1 = 0');

            return;
        }

        $parameter = 'idFilter' . str_replace('.', '_', ltrim($this->field, '_'));

        $queryBuilder->andWhere($queryBuilder->expr()->eq($this->field, ':' . $parameter))
            ->setParameter($parameter, (int) $value);
    }
}
