<?php declare(strict_types=1);

namespace Tests\Unit;

use App\Core\AccessAuthorizator;
use App\Model\Enum\AccessResource;
use App\Model\Enum\BuiltInRole;
use Tests\Support\UnitTester;

class AccessAuthorizatorCest
{
    public function onlyTheAdministratorMayUseTheAdministration(UnitTester $I) : void
    {
        $authorizator = new AccessAuthorizator();

        foreach (AccessResource::cases() as $resource) {
            $I->assertTrue($authorizator->isAllowed(BuiltInRole::Admin->value, $resource->value, null));
            $I->assertFalse($authorizator->isAllowed(BuiltInRole::Normal->value, $resource->value, null));
            $I->assertFalse($authorizator->isAllowed('guest', $resource->value, null));
        }
    }

    /** an administrator can add a role to the database: it must not break the pages */
    public function aRoleOfTheDatabaseOnlyMayNothing(UnitTester $I) : void
    {
        $I->assertFalse(new AccessAuthorizator()->isAllowed('Editor', AccessResource::Users->value, null));
    }
}
