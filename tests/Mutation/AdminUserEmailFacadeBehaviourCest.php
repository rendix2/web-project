<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Facade\AdminUserEmailFacade;
use Tests\Support\MutationTester;

/**
 * What AdminUserEmailFacade promises: the change of the e-mail says whether it changed anything (also for an address with accents).
 *
 * Target: app/Model/Facade/AdminUserEmailFacade.php
 * Missed because: the same-address check of changeEmail() was not asserted
 * Found: 2026-12-17 by `make infection` (the facade was split by action 2026-12-18)
 */
class AdminUserEmailFacadeBehaviourCest
{
    public function theAdministratorChangeOfTheEmailSaysWhetherItChangedAnything(MutationTester $I) : void
    {
        $user = $I->createUser('infacemail');
        $facade = $I->grabService(AdminUserEmailFacade::class);
        $oldEmail = $user->email;
        $newEmail = 'infacnew' . random_int(100000, 999999) . '@example.com';

        $I->assertFalse($facade->changeEmail($user->uuid->toString(), strtoupper($oldEmail)), 'The same address in capitals is a change.');
        $I->assertSame($oldEmail, $I->reload(UserEntity::class, $user->id)?->email);

        $I->assertTrue($facade->changeEmail($user->uuid->toString(), $newEmail));

        $I->assertSame($newEmail, $I->reload(UserEntity::class, $user->id)?->email);
        $I->assertSame(
            1,
            $I->em()
                ->getRepository(UserEmailEntity::class)
                ->count(
                    [
                        'user' => $user->id,
                        'email' => $newEmail,
                    ],
                ),
            'The history does not remember the new address.'
        );
        $I->assertStringContainsString($newEmail, $I->sentMail($oldEmail), 'The old address was not told.');
    }

    public function theSameAddressIsRecognizedAlsoWithAccentedCapitals(MutationTester $I) : void
    {
        $user = $I->createUser('infacaccent');
        $facade = $I->grabService(AdminUserEmailFacade::class);
        $local = 'ěščř' . random_int(100000, 999999);
        // the address is stored lower case and asked for with capitals, and the other way round
        $user->email = $local . '@example.com';
        $I->em()->flush();
        $I->assertFalse($facade->changeEmail($user->uuid->toString(), mb_strtoupper($local) . '@Example.com'), 'The accented capitals are another address.');

        $user->email = mb_strtoupper($local) . '@example.com';
        $I->em()->flush();
        $I->assertFalse(
            $facade->changeEmail($user->uuid->toString(), $local . '@example.com'),
            'The accented capitals in the stored address are another address.'
        );
    }
}
