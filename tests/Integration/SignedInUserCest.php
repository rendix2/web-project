<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Core\SignedInUser;
use Nette\Application\BadRequestException;
use Nette\Security\User;
use Tests\Support\IntegrationTester;

class SignedInUserCest
{
    public function nobodyIsSignedIn(IntegrationTester $I) : void
    {
        $signedInUser = $I->grabService(SignedInUser::class);

        $I->assertNull($signedInUser->id());
        $I->assertNull($signedInUser->find());
        $I->expectThrowable(BadRequestException::class, static fn () => $signedInUser->get());
    }

    public function theSignedInAdministratorIsTyped(IntegrationTester $I) : void
    {
        $I->loginAsAdmin();
        $I->amOnPage('/');
        $signedInUser = $I->grabService(SignedInUser::class);

        $I->assertIsInt($signedInUser->id());
        $I->assertSame($signedInUser->id(), $signedInUser->get()->id);
    }

    /**
     * Target: SignedInUser::id(). Missed because: `Nette\Security\User::getId()` is null for a visitor who never signed in, so a test of "nobody"
     * cannot tell the explicit `return null` from the fall through. A session that ended (logout(false) keeps the identity, as an expired
     * session does) still has an id in the identity, but nobody is signed in.
     * Found: Infection of the changed lines, 2026-12-21.
     */
    public function aSessionThatEndedKeepsItsIdentityButNobodyIsSignedIn(IntegrationTester $I) : void
    {
        $I->loginAsAdmin();
        $I->amOnPage('/');
        $user = $I->grabService(User::class);
        $signedInUser = $I->grabService(SignedInUser::class);
        $I->assertIsInt($signedInUser->id());

        $user->logout(false);

        $I->assertNotNull($user->getId(), 'The identity stays after logout(false): this is what the test needs.');
        $I->assertNull($signedInUser->id());
        $I->assertNull($signedInUser->find());
    }
}
