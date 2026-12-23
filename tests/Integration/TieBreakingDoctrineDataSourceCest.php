<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserEntity;
use App\UI\Grid\SecuredDatagrid;
use Contributte\Datagrid\Utils\Sorting;
use Doctrine\ORM\QueryBuilder;
use Tests\Support\IntegrationTester;

/**
 * The order of the rows of a grid without a paginator ends with the primary key (TieBreakingDoctrineDataSource), against the database.
 */
class TieBreakingDoctrineDataSourceCest
{
    public function thePrimaryKeyOfTheGridEndsTheOrder(IntegrationTester $I) : void
    {
        $queryBuilder = $this->users($I);
        $grid = new SecuredDatagrid();
        $grid->setPrimaryKey('uuid');
        $grid->setDataSource($queryBuilder);

        $grid->getDataModel()->filterData(null, new Sorting([]), []);

        $I->assertSame('SELECT _user FROM ' . UserEntity::class . ' _user ORDER BY _user.uuid ASC', $queryBuilder->getDQL());
    }

    public function theKeyIsNotAddedTwiceWhenTheUserSortsByIt(IntegrationTester $I) : void
    {
        $queryBuilder = $this->users($I);
        $grid = $this->grid($queryBuilder);

        $grid->getDataModel()->filterData(null, new Sorting(['id' => 'DESC']), []);

        $I->assertSame('SELECT _user FROM ' . UserEntity::class . ' _user ORDER BY _user.id DESC', $queryBuilder->getDQL());
    }

    public function theKeyEndsTheOrderOfEverySortCallback(IntegrationTester $I) : void
    {
        $queryBuilder = $this->users($I);
        $grid = $this->grid($queryBuilder);
        $byState = static function (QueryBuilder $builder) : void {
            $builder->orderBy('_user.isActive', 'ASC');
        };

        $grid->getDataModel()->filterData(null, new Sorting([], $byState), []);

        $I->assertSame(
            'SELECT _user FROM ' . UserEntity::class . ' _user ORDER BY _user.isActive ASC, _user.id ASC',
            $queryBuilder->getDQL(),
        );
    }

    /**
     * PostgreSQL refuses to order a grouped query by a key that is neither grouped nor aggregated.
     */
    public function aGroupedQueryIsLeftAsItIs(IntegrationTester $I) : void
    {
        $queryBuilder = $this->users($I)
            ->select('_user.isActive')
            ->groupBy('_user.isActive');
        $grid = $this->grid($queryBuilder);

        $rows = $grid->getDataModel()->filterData(null, new Sorting(['isActive' => 'ASC']), []);

        $I->assertNotSame([], $rows);
        $I->assertSame(
            'SELECT _user.isActive FROM ' . UserEntity::class . ' _user GROUP BY _user.isActive ORDER BY _user.isActive ASC',
            $queryBuilder->getDQL(),
        );
    }

    private function users(IntegrationTester $I) : QueryBuilder
    {
        return $I->grabService(EntityManagerDecorator::class)
            ->getRepository(UserEntity::class)
            ->createQueryBuilder('_user');
    }

    private function grid(QueryBuilder $queryBuilder) : SecuredDatagrid
    {
        $grid = new SecuredDatagrid();
        $grid->setDataSource($queryBuilder);

        return $grid;
    }
}
