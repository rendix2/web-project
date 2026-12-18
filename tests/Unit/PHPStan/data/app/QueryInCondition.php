<?php declare(strict_types=1);

namespace Fixture;

use Doctrine\ORM\EntityManagerInterface;

class QueryInCondition
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function run(int $id) : ?object
    {
        if ($this->em->getRepository(\stdClass::class)->find($id) === null) {
            return null;
        }

        $found = $this->em->getRepository(\stdClass::class)->find($id);

        if ($found === null) {
            return null;
        }

        $name = $this->em->getRepository(\stdClass::class)->find($id) !== null ? 'a' : 'b';

        while ($this->em->find(\stdClass::class, $id) !== null) {
            break;
        }

        if (strlen($name) > 1 && count([$id]) === 1) {
            return $found;
        }

        return $found;
    }
}
