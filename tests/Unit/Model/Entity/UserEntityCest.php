<?php declare(strict_types=1);

namespace Tests\Unit\Model\Entity;

use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserActivationEntity;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Entity\UserEntity;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use DateTimeImmutable;
use Tests\Support\UnitTester;

/**
 * UserEntity: the methods of the entity that keep the two sides of a relation and the history in step. A data object without a database.
 */
class UserEntityCest
{
    public function aNewUserHasNothingInItsCollections(UnitTester $I) : void
    {
        $user = new UserEntity(new DateTimeImmutable());

        $I->assertCount(0, $user->roles);
        $I->assertCount(0, $user->emails);
        $I->assertCount(0, $user->passwords);
        $I->assertCount(0, $user->activationKeys);
        $I->assertCount(0, $user->autoLogins);
        $I->assertNull($user->updatedAt);
    }

    public function changingTheEmailSetsItAndRemembersEveryAddress(UnitTester $I) : void
    {
        $user = new UserEntity(new DateTimeImmutable());

        $user->changeEmail('first@example.com', new DateTimeImmutable());
        $user->changeEmail('second@example.com', new DateTimeImmutable());

        $I->assertSame('second@example.com', $user->email);
        $I->assertCount(2, $user->emails);
        $history = [];

        foreach ($user->emails as $row) {
            $I->assertSame($user, $row->user);
            $history[] = $row->email;
        }

        $I->assertSame(['first@example.com', 'second@example.com'], $history);
    }

    public function changingThePasswordSetsTheHashAndRemembersEveryOne(UnitTester $I) : void
    {
        $user = new UserEntity(new DateTimeImmutable());

        $user->changePassword('hash-one', new DateTimeImmutable());
        $user->changePassword('hash-two', new DateTimeImmutable());

        $I->assertSame('hash-two', $user->password);
        $I->assertCount(2, $user->passwords);
        $hashes = [];

        foreach ($user->passwords as $row) {
            $I->assertSame($user, $row->user);
            $hashes[] = $row->password;
        }

        $I->assertSame(['hash-one', 'hash-two'], $hashes);
    }

    public function aRoleIsAddedAndRemovedOnBothSides(UnitTester $I) : void
    {
        $user = new UserEntity(new DateTimeImmutable());
        $admin = new RoleEntity(new DateTimeImmutable());
        $normal = new RoleEntity(new DateTimeImmutable());

        $user->addRoleEntity($admin);
        $user->addRoleEntity($normal);

        $I->assertCount(2, $user->roles);
        $I->assertTrue($admin->users->contains($user));
        $I->assertTrue($normal->users->contains($user));

        $user->removeRoleEntity($admin);

        $I->assertCount(1, $user->roles);
        $I->assertFalse($user->roles->contains($admin));
        $I->assertFalse($admin->users->contains($user), 'The role still holds the user.');
        $I->assertTrue($normal->users->contains($user), 'The other role lost the user.');
    }

    public function aStayLoggedInRecordIsAddedToTheUser(UnitTester $I) : void
    {
        $user = new UserEntity(new DateTimeImmutable());
        $record = new UserAutoLoginEntity(new DateTimeImmutable());

        $user->addAutoLoginEntity($record);

        $I->assertTrue($user->autoLogins->contains($record));
    }

    /**
     * @param Example<int, bool> $example
     */
    #[DataProvider('decisions')]
    public function anAdministratorDecisionEndsTheWaitingActivationUnlessItStayedInactive(UnitTester $I, Example $example) : void
    {
        $wasActive = $example[0];
        $isActive = $example[1];
        assert(is_bool($wasActive) && is_bool($isActive));
        $user = new UserEntity(new DateTimeImmutable());
        $user->isActive = $isActive;
        $user->addUserActivationEntity(new UserActivationEntity(new DateTimeImmutable()));

        $user->forgetActivationDecidedByAdmin($wasActive);

        $ends = $example[2];
        assert(is_bool($ends));

        $I->assertCount(
            $ends ? 0 : 1,
            $user->activationKeys,
            'was active ' . var_export($wasActive, true) . ', is active ' . var_export($isActive, true)
        );
    }

    /**
     * @return array<string, array{0: bool, 1: bool, 2: bool}>
     */
    protected function decisions() : array
    {
        return [
            'still inactive: the registration keeps its activation' => [false, false, false],
            'activated by the administrator' => [false, true, true],
            'deactivated by the administrator' => [true, false, true],
            'stayed active' => [true, true, true],
        ];
    }
}
