<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Facade\AdministratorCreateFacade;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use DateTimeImmutable;
use Tests\Support\MutationTester;

/**
 * What the first administrator is refused for, argument by argument.
 *
 * Target: app/Model/Facade/AdministratorCreateFacade.php
 * Missed because: the command test tried only a weak password, a typo and a taken user name
 * Found: 2026-12-25 by `make infection`
 */
class AdministratorCreateFacadeCest
{
    private const string LENGTH = 'Every argument needs 1 to 512 characters.';

    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('texts')]
    public function everyTextIsNeededAndHasTheLengthOfItsColumn(MutationTester $I, Example $example) : void
    {
        $empty = ['admintext', 'admintext@example.com', 'First', 'Admin'];
        $index = $example[0];
        assert(is_int($index));
        $empty[$index] = '';
        $long = ['admintext', 'admintext@example.com', 'First', 'Admin'];
        $long[$index] = str_repeat('a', 513);
        $facade = $I->grabService(AdministratorCreateFacade::class);

        $I->assertContains(self::LENGTH, $facade->create($empty[0], $empty[1], $empty[2], $empty[3], MutationTester::PASSWORD));
        $I->assertContains(self::LENGTH, $facade->create($long[0], $long[1], $long[2], $long[3], MutationTester::PASSWORD));
    }

    public function aNameOfTheLengthOfTheColumnIsTaken(MutationTester $I) : void
    {
        $username = 'adminlong' . random_int(100000, 999999);
        $facade = $I->grabService(AdministratorCreateFacade::class);

        $errors = $facade->create($username, $username . '@example.com', str_repeat('a', 512), 'Admin', MutationTester::PASSWORD);

        $I->assertSame([], $errors);
        $user = $I->em()->getRepository(UserEntity::class)->findOneByUsername($username);
        $I->assertNotNull($user);
        $I->trackCreatedEntity(UserEntity::class, $user->id);
    }

    public function aTakenEmailAloneAndEveryOtherReasonAreSaid(MutationTester $I) : void
    {
        $taken = $I->createUser('admintakenmail');
        $facade = $I->grabService(AdministratorCreateFacade::class);

        $I->assertSame(
            ['The user name or the e-mail is taken.'],
            $facade->create('adminfreename', $taken->email, 'First', 'Admin', MutationTester::PASSWORD),
        );
        $I->assertCount(2, $facade->create('adminfreename', 'no-email', 'First', 'Admin', 'abc'));
    }

    public function anAddressAnotherAccountHadBeforeIsTakenAsInTheForms(MutationTester $I) : void
    {
        $other = $I->createUser('adminhistory');
        $old = new UserEmailEntity(new DateTimeImmutable());
        $old->user = $other;
        $old->email = 'old-' . $other->email;
        $other->addUserEmailEntity($old);
        $I->em()->persist($old);
        $I->em()->flush();

        $errors = $I->grabService(AdministratorCreateFacade::class)
            ->create('adminfreename', 'old-' . $other->email, 'First', 'Admin', MutationTester::PASSWORD);

        $I->assertSame(['The user name or the e-mail is taken.'], $errors);
    }

    /**
     * @return list<array{int}>
     */
    protected function texts() : array
    {
        return [[0], [1], [2], [3]];
    }
}
