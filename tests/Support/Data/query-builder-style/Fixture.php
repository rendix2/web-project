<?php declare(strict_types=1);

// the fixture of QueryBuilderStyleRule: a chain on one line is part of what it checks
// phpcs:disable Rendix2.Formatting.MethodChainOnNewLine

namespace Tests\Support\Data\QueryBuilderStyle;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

/**
 * Fixtures of QueryBuilderStyleRule: a line with `// expect: <identifier>` must be reported with exactly that identifier, no other
 * line may be reported (tests/Unit/QueryBuilderStyleRuleCest). Excluded from the analysis of the application.
 */
class Fixture
{
    public function __construct(
        private readonly EntityManagerInterface $em,
    )
    {
    }

    public function theStyleOfTheUser(int $id, string $name) : mixed
    {
        return $this->em->getRepository(Subject::class)
            ->createQueryBuilder('_person')
            ->select('_person')
            ->addSelect('_town')
            ->leftJoin('_person.birthTown', '_town')
            ->addSelect('_father')
            ->leftJoin('_person.father', '_father')
            ->where('_person.id = :id')
            ->setParameter('id', $id)
            ->andWhere('_person.name = :name')
            ->setParameter('name', $name)
            ->getQuery()
            ->getResult();
    }

    public function scalarQueryNeedsNoAddSelect() : mixed
    {
        return $this->em->getRepository(Subject::class)
            ->createQueryBuilder('_person')
            ->select('_town.name')
            ->join('_person.birthTown', '_town')
            ->getQuery()
            ->getResult();
    }

    public function compoundConditionThroughTheExpressionBuilder(int $id) : mixed
    {
        $queryBuilder = $this->em->getRepository(Subject::class)->createQueryBuilder('_person');

        return $queryBuilder
            ->select('_person')
            ->where($queryBuilder->expr()->orX('_person.father = :id', '_person.mother = :id'))
            ->setParameter('id', $id)
            ->getQuery()
            ->getResult();
    }

    public function subqueryAndBetweenAreOneCondition() : mixed
    {
        return $this->em->getRepository(Subject::class)
            ->createQueryBuilder('_person')
            ->select('_person')
            ->where('_person.birthYear BETWEEN :from AND :to')
            ->setParameter('from', 1900)
            ->setParameter('to', 1950)
            ->andWhere('NOT EXISTS (SELECT _child.id FROM ' . Subject::class . ' _child WHERE _child.father = _person OR _child.mother = _person)')
            ->getQuery()
            ->getResult();
    }

    public function startsAtTheEntityManager() : QueryBuilder
    {
        return $this->em->createQueryBuilder() // expect: queryBuilder.noRepository
            ->select('_person')
            ->from(Subject::class, '_person');
    }

    public function selectsSeveralAliases() : mixed
    {
        return $this->em->getRepository(Subject::class)
            ->createQueryBuilder('_person')
            ->select('_person', '_town') // expect: queryBuilder.selectOneAlias
            ->addSelect('_town')
            ->leftJoin('_person.birthTown', '_town')
            ->getQuery()
            ->getResult();
    }

    public function joinIsNotSelected() : mixed
    {
        return $this->em->getRepository(Subject::class)
            ->createQueryBuilder('_person')
            ->select('_person')
            ->leftJoin('_person.birthTown', '_town') // expect: queryBuilder.joinWithoutSelect
            ->getQuery()
            ->getResult();
    }

    public function addSelectIsNotDirectlyInFrontOfItsJoin() : mixed
    {
        return $this->em->getRepository(Subject::class)
            ->createQueryBuilder('_person')
            ->select('_person')
            ->addSelect('_town')
            ->addSelect('_father')
            ->leftJoin('_person.birthTown', '_town') // expect: queryBuilder.joinWithoutSelect
            ->leftJoin('_person.father', '_father') // expect: queryBuilder.joinWithoutSelect
            ->getQuery()
            ->getResult();
    }

    public function parametersAreCollectedAtTheEnd(int $id, string $name) : mixed
    {
        return $this->em->getRepository(Subject::class)
            ->createQueryBuilder('_person')
            ->select('_person')
            ->where('_person.id = :id')
            ->andWhere('_person.name = :name') // expect: queryBuilder.parameterNotAfterCondition
            ->setParameter('id', $id)
            ->setParameter('name', $name)
            ->getQuery()
            ->getResult();
    }

    public function conditionWithoutItsParameter(int $id) : mixed
    {
        return $this->em->getRepository(Subject::class)
            ->createQueryBuilder('_person')
            ->select('_person')
            ->where('_person.id = :id')
            ->getQuery() // expect: queryBuilder.parameterNotAfterCondition
            ->getResult();
    }

    public function compoundConditionAsText(int $id) : mixed
    {
        return $this->em->getRepository(Subject::class)
            ->createQueryBuilder('_person')
            ->select('_person')
            ->where('_person.father = :id OR _person.mother = :id') // expect: queryBuilder.compoundCondition
            ->setParameter('id', $id)
            ->getQuery()
            ->getResult();
    }

    public function variableInTheDql(string $column, int $id) : mixed
    {
        return $this->em->getRepository(Subject::class)
            ->createQueryBuilder('_person')
            ->select('_person')
            ->where('_person.' . $column . ' = :id') // expect: queryBuilder.variableInCondition
            ->setParameter('id', $id)
            ->getQuery()
            ->getResult();
    }

    public function subQueryPutIntoAnotherNeedsNoParameters(string $name) : mixed
    {
        $sub = $this->em
            ->getRepository(Subject::class)
            ->createQueryBuilder('_child')
            ->select('_child.id')
            ->where('_child.name = :name')
            ->andWhere('_child.father = _person');

        return $this->em
            ->getRepository(Subject::class)
            ->createQueryBuilder('_person')
            ->select('_person')
            ->where(
                $this->em
                    ->getExpressionBuilder()
                    ->exists($sub->getDQL()),
            )
            ->setParameter('name', $name)
            ->getQuery()
            ->getResult();
    }

    public function inlineSubQueryNeedsNoParameters(string $name) : mixed
    {
        return $this->em
            ->getRepository(Subject::class)
            ->createQueryBuilder('_person')
            ->select('_person')
            ->where(
                $this->em
                    ->getExpressionBuilder()
                    ->exists(
                        $this->em
                            ->getRepository(Subject::class)
                            ->createQueryBuilder('_child')
                            ->select('_child.id')
                            ->where('_child.name = :name')
                            ->andWhere('_child.father = _person')
                            ->getDQL(),
                    ),
            )
            ->setParameter('name', $name)
            ->getQuery()
            ->getResult();
    }

    public function subQueryPutNowhereStillNeedsItsParameter() : string
    {
        $sub = $this->em
            ->getRepository(Subject::class)
            ->createQueryBuilder('_child')
            ->select('_child.id')
            ->where('_child.name = :name')
            ->andWhere('_child.father = _person'); // expect: queryBuilder.parameterNotAfterCondition

        return $sub->getDQL();
    }

    public function outerQueryStillNeedsItsParameter(string $name) : mixed
    {
        $sub = $this->em
            ->getRepository(Subject::class)
            ->createQueryBuilder('_child')
            ->select('_child.id')
            ->where('_child.name = :name')
            ->andWhere('_child.father = _person');

        return $this->em
            ->getRepository(Subject::class)
            ->createQueryBuilder('_person')
            ->select('_person')
            ->where('_person.name = :name')
            ->andWhere( // expect: queryBuilder.parameterNotAfterCondition
                $this->em
                    ->getExpressionBuilder()
                    ->exists($sub->getDQL()),
            )
            ->setParameter('name', $name)
            ->getQuery()
            ->getResult();
    }
}
