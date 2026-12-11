<?php declare(strict_types=1);

namespace Tests\Unit;

use App\UI\Grid\IdFilterCondition;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Codeception\Stub;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query\Expr;
use Doctrine\ORM\Query\Parameter;
use Doctrine\ORM\QueryBuilder;
use Tests\Support\UnitTester;

/**
 * The condition of an ID column filter, without a database: a whole number is compared as an integer, anything else matches
 * nothing and sets no parameter. Written for the mutants Infection let survive (2026-12-11).
 */
class IdFilterConditionCest
{
    /**
     * @param Example<int, mixed> $example
     */
    #[DataProvider('numbers')]
    public function aWholeNumberIsComparedAsInteger(UnitTester $I, Example $example) : void
    {
        $queryBuilder = $this->filter($example[0]);

        $I->assertSame('_user.id = :idFilteruser_id', $this->where($queryBuilder));

        $parameters = [];

        /** @var Parameter $parameter */
        foreach ($queryBuilder->getParameters() as $parameter) {
            $parameters[$parameter->getName()] = $parameter->getValue();
        }

        $I->assertSame(['idFilteruser_id' => $example[1]], $parameters);
    }

    /**
     * @param Example<int, mixed> $example
     */
    #[DataProvider('junk')]
    public function anythingElseMatchesNothing(UnitTester $I, Example $example) : void
    {
        $queryBuilder = $this->filter($example[0]);

        $I->assertSame('1 = 0', $this->where($queryBuilder));
        $I->assertCount(0, $queryBuilder->getParameters());
    }

    /**
     * @return list<array{mixed, int}>
     */
    protected function numbers() : array
    {
        return [
            ['5', 5],
            [' 42 ', 42],
            [7, 7],
            ['999999999999999999', 999999999999999999],
        ];
    }

    /**
     * @return list<array{mixed}>
     */
    protected function junk() : array
    {
        return [
            ['abc'],
            ['1a'],
            ['a1'],
            ['1.5'],
            ['-1'],
            [''],
            ['9999999999999999999'],
            [null],
            [['5']],
        ];
    }

    private function filter(mixed $value) : QueryBuilder
    {
        $em = Stub::makeEmpty(EntityManagerInterface::class, ['getExpressionBuilder' => new Expr()]);
        $queryBuilder = new QueryBuilder($em);

        new IdFilterCondition('_user.id')($queryBuilder, $value);

        return $queryBuilder;
    }

    private function where(QueryBuilder $queryBuilder) : string
    {
        $where = $queryBuilder->getDQLPart('where');

        return $where instanceof Expr\Andx ? (string) $where : '';
    }
}
