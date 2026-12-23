<?php declare(strict_types=1);

namespace App\Model\Repository;

use App\Model\Entity\LanguageEntity;
use Doctrine\ORM\EntityRepository;

/**
 * @extends EntityRepository<LanguageEntity>
 */
class LanguageRepository extends EntityRepository
{
    /**
     * The languages for a select: id => name (the name of the language in itself), by the name.
     *
     * @return array<int, string>
     */
    public function findPairs() : array
    {
        /** @var list<array{id: int|string, name: string}> $rows */
        $rows = $this->createQueryBuilder('_l')
            ->select('_l.id')
            ->addSelect('_l.name')
            ->orderBy('_l.name', 'ASC')
            ->addOrderBy('_l.id', 'ASC')
            ->getQuery()
            ->getArrayResult();
        $pairs = [];

        foreach ($rows as $row) {
            $pairs[(int) $row['id']] = $row['name'];
        }

        return $pairs;
    }
}
