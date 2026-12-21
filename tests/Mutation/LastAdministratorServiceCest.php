<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\BuiltInRole;
use App\Service\LastAdministratorService;
use Doctrine\DBAL\Exception\DriverException;
use Tests\Support\Concurrency\DatabaseConnection;
use Tests\Support\Concurrency\RowLock;
use Tests\Support\MutationTester;

/**
 * Who is the last active administrator (LastAdministratorService::isLast()): only an ACTIVE user with the role Admin, and only when no other
 * active user has it. The database has other administrators (the fixture one), so every case runs inside a transaction that deactivates them
 * and is ROLLED BACK.
 *
 * Target: app/Service/LastAdministratorService.php
 * Missed because: the dev database always has another administrator, so `true` was never expected; the inactive and the non administrator
 * were never asked while no administrator existed; the lock of the administrators (`lockAdministrators()`) is watched only by the Concurrency
 * suite, which Infection does not run, so the removed call survived
 * Found: 2026-12-18 by `make infection`; the lock 2026-12-21 by the Mutant workflow on the commit that added it
 */
class LastAdministratorServiceCest
{
    public function theOnlyActiveAdministratorIsTheLastOne(MutationTester $I) : void
    {
        $admin = $this->administrator($I, 'inlastonly');

        $this->withoutOtherAdministrators(
            $I,
            [$admin->id],
            function () use ($I, $admin) : void {
                $I->assertTrue($I->grabService(LastAdministratorService::class)->isLast($admin));
            },
        );
    }

    public function oneOfTwoActiveAdministratorsIsNotTheLastOne(MutationTester $I) : void
    {
        $first = $this->administrator($I, 'inlastfirst');
        $second = $this->administrator($I, 'inlastsecond');

        $this->withoutOtherAdministrators(
            $I,
            [$first->id, $second->id],
            function () use ($I, $first, $second) : void {
                $service = $I->grabService(LastAdministratorService::class);
                $I->assertFalse($service->isLast($first));
                $I->assertFalse($service->isLast($second));

                // the other one is deactivated: the first is the last now (and the deactivated one is not)
                $second->isActive = false;
                $I->em()->flush();

                $I->assertTrue($service->isLast($first));
                $I->assertFalse($service->isLast($second));
            },
        );
    }

    public function theRoleAdminAmongOtherRolesCounts(MutationTester $I) : void
    {
        $normal = $this->role($I, BuiltInRole::Normal);
        $adminRole = $this->role($I, BuiltInRole::Admin);
        $normalFirst = $I->createUser('inlastnf');
        $normalFirst->addRoleEntity($normal);
        $normalFirst->addRoleEntity($adminRole);
        $adminFirst = $I->createUser('inlastaf');
        $adminFirst->addRoleEntity($adminRole);
        $adminFirst->addRoleEntity($normal);
        $I->em()->flush();

        // each of the two has the role Admin and the other one has it too: neither is the last
        $this->withoutOtherAdministrators(
            $I,
            [$normalFirst->id, $adminFirst->id],
            function () use ($I, $normalFirst, $adminFirst) : void {
                $service = $I->grabService(LastAdministratorService::class);
                $I->assertFalse($service->isLast($normalFirst));
                $I->assertFalse($service->isLast($adminFirst));

                $adminFirst->isActive = false;
                $I->em()->flush();

                // the role is found whatever its place in the list
                $I->assertTrue($service->isLast($normalFirst));
            },
        );
    }

    public function aUserThatIsNotAnActiveAdministratorIsNeverTheLastOne(MutationTester $I) : void
    {
        $normal = $I->createUser('inlastnormal', true, BuiltInRole::Normal->value);
        $inactive = $this->administrator($I, 'inlastoff');
        $inactive->isActive = false;
        $I->em()->flush();

        // no active administrator exists at all: an inactive administrator and an ordinary user are still not "the last administrator"
        $this->withoutOtherAdministrators(
            $I,
            [$inactive->id],
            function () use ($I, $normal, $inactive) : void {
                $service = $I->grabService(LastAdministratorService::class);
                $I->assertFalse($service->isLast($inactive));
                $I->assertFalse($service->isLast($normal));
            },
        );
    }

    public function askingTakesTheLockOfTheAdministratorsAndWaitsForAnotherTransaction(MutationTester $I) : void
    {
        // made BEFORE the lock: giving a user the role Admin waits for a transaction that holds the row of the role (FOR KEY SHARE of the key)
        $user = $this->administrator($I, 'inlocked');
        $admin = $this->role($I, BuiltInRole::Admin);
        $table = $I->em()->getClassMetadata(RoleEntity::class)->getTableName();
        $connection = $I->em()->getConnection();
        // another transaction holds the row of the role Admin, as a request that is just deciding about the administrators does
        $other = new RowLock(new DatabaseConnection($connection->getParams())->open(), $table, $admin->id);
        $service = $I->grabService(LastAdministratorService::class);
        $message = '';

        $connection->beginTransaction();

        try {
            // a waiting query ends with an error after 300 ms instead of for ever (the lock is let go in the `finally`)
            $connection->executeStatement("SET LOCAL lock_timeout = '300ms'");

            try {
                $service->isLast($user);
            } catch (DriverException $exception) {
                $message = $exception->getMessage();
            }
        } finally {
            $other->release();
            $connection->rollBack();
            $I->em()->clear();
        }

        $I->assertStringContainsString('lock timeout', $message, 'The question did not wait for the lock of the administrators.');
    }

    private function administrator(MutationTester $I, string $label) : UserEntity
    {
        $user = $I->createUser($label, true, BuiltInRole::Admin->value);
        $I->assertNotNull($I->em()->getRepository(UserEntity::class)->find($user->id));

        return $user;
    }

    private function role(MutationTester $I, BuiltInRole $name) : RoleEntity
    {
        $role = $I->em()->getRepository(RoleEntity::class)->findOneBy(['name' => $name->value]);
        $I->assertNotNull($role);

        return $role;
    }

    /**
     * Runs the check with every administrator except the given users deactivated, and rolls everything back.
     *
     * @param list<int> $keep
     * @param callable(): void $check
     */
    private function withoutOtherAdministrators(MutationTester $I, array $keep, callable $check) : void
    {
        $admin = $this->role($I, BuiltInRole::Admin);
        $connection = $I->em()->getConnection();
        $connection->beginTransaction();

        try {
            foreach ($admin->users as $user) {
                if (!in_array($user->id, $keep, true)) {
                    $user->isActive = false;
                }
            }

            $I->em()->flush();
            $check();
        } finally {
            $connection->rollBack();
            $I->em()->clear();
        }
    }
}
