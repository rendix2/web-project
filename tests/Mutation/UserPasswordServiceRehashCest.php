<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Service\UserPasswordService;
use Nette\Security\Passwords;
use Tests\Support\MutationTester;

/**
 * The hash of a password with outdated settings is made again, one with today's settings is left alone, and the answer says which happened.
 *
 * Target: app/Service/UserPasswordService.php
 * Missed because: only the path that rehashes was asserted (through a page), the answer `false` of an up to date hash never
 * Found: 2026-12-18 by `make infection`
 */
class UserPasswordServiceRehashCest
{
    public function anUpToDateHashIsLeftAlone(MutationTester $I) : void
    {
        $user = $I->createUser('inrehashok');
        $hash = $user->password;
        $I->assertFalse($I->grabService(Passwords::class)->needsRehash($hash));

        $changed = $I->grabService(UserPasswordService::class)->rehashIfNeeded($user, MutationTester::PASSWORD);

        $I->assertFalse($changed);
        $I->assertSame($hash, $user->password);
    }

    public function anOutdatedHashIsMadeAgain(MutationTester $I) : void
    {
        $user = $I->createUser('inrehashold');
        $weak = password_hash(MutationTester::PASSWORD, PASSWORD_BCRYPT, ['cost' => 4]);
        $user->password = $weak;
        $passwords = $I->grabService(Passwords::class);
        $I->assertTrue($passwords->needsRehash($weak));

        $changed = $I->grabService(UserPasswordService::class)->rehashIfNeeded($user, MutationTester::PASSWORD);

        $I->assertTrue($changed);
        $I->assertNotSame($weak, $user->password);
        $I->assertTrue($passwords->verify(MutationTester::PASSWORD, $user->password));
        $I->assertFalse($passwords->needsRehash($user->password));
    }
}
