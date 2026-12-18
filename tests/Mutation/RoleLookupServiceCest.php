<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\RoleEntity;
use App\Service\RecordIdService;
use App\Service\RoleLookupService;
use Codeception\Stub;
use RuntimeException;
use Tests\Support\MutationTester;

/**
 * A role by the id of an address: a malformed id is a role that does not exist and costs no query.
 *
 * Target: app/Service/RoleLookupService.php
 * Missed because: `findOneBy(['id' => null])` also finds nothing, so the answer is the same without the early `return null`; only the
 * query that should never be asked tells them apart
 * Found: 2026-12-18 by `make infection` (the diff of c610acb)
 */
class RoleLookupServiceCest
{
    public function malformedIdIsNullWithoutQuery(MutationTester $I) : void
    {
        $em = Stub::makeEmpty(
            EntityManagerDecorator::class,
            [
                'getRepository' => static function () : never {
                    throw new RuntimeException('The database was asked for a malformed id.');
                },
            ],
        );
        $service = new RoleLookupService($em, new RecordIdService());

        $ids = ['abc', '0', '-1', '1.5', ' 1', '99999999999999999999', ''];

        foreach ($ids as $id) {
            $I->assertNull($service->byId($id), '"' . $id . '"');
        }
    }

    public function aKnownIdIsTheRoleAndAnUnknownOneIsNull(MutationTester $I) : void
    {
        $role = $I->em()->getRepository(RoleEntity::class)->findOneBy(['name' => 'Admin']);
        $I->assertNotNull($role);
        $service = $I->grabService(RoleLookupService::class);

        $I->assertSame($role, $service->byId((string) $role->id));
        $I->assertNull($service->byId('9223372036854775807'));
    }
}
