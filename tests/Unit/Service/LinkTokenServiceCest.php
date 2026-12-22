<?php declare(strict_types=1);

namespace Tests\Unit\Service;

use App\Service\LinkTokenService;
use Tests\Support\UnitTester;

/**
 * LinkTokenService: the token of a link is 64 random hex characters, the database holds only its SHA-256 hash.
 */
class LinkTokenServiceCest
{
    public function aTokenIs64LowerCaseHexCharacters(UnitTester $I) : void
    {
        $token = new LinkTokenService()->generate();

        $I->assertMatchesRegularExpression('~^[0-9a-f]{64}$~', $token);
    }

    public function everyTokenIsDifferent(UnitTester $I) : void
    {
        $service = new LinkTokenService();
        $tokens = [];

        for ($i = 0; $i < 50; $i++) {
            $tokens[] = $service->generate();
        }

        $I->assertCount(50, array_unique($tokens));
    }

    public function theHashIsTheSha256OfTheToken(UnitTester $I) : void
    {
        $service = new LinkTokenService();

        // a known vector of SHA-256
        $I->assertSame('ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad', $service->hash('abc'));
        $I->assertSame(hash('sha256', 'x'), $service->hash('x'));
    }

    public function theHashIsNotTheTokenAndDiffersForAnotherToken(UnitTester $I) : void
    {
        $service = new LinkTokenService();
        $token = $service->generate();

        $I->assertNotSame($token, $service->hash($token));
        $I->assertSame($service->hash($token), $service->hash($token));
        $I->assertNotSame($service->hash($token), $service->hash($token . '0'));
        $I->assertSame(64, strlen($service->hash($token)));
    }
}
