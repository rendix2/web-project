<?php declare(strict_types=1);

namespace App\Service;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\RoleEntity;
use App\Model\Rule\RecordIdRule;

/**
 * A role by the id from an address or a grid: a malformed id is a role that does not exist, not a database error.
 */
class RoleLookupService
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly RecordIdRule $recordIdRule,
    )
    {
    }

    public function byId(string $id) : ?RoleEntity
    {
        $parsed = $this->recordIdRule->parse($id);

        if ($parsed === null) {
            return null;
        }

        return $this->em->getRepository(RoleEntity::class)->findOneBy(['id' => $parsed]);
    }
}
