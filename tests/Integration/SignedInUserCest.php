<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Core\SignedInUser;
use Nette\Application\BadRequestException;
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
}
