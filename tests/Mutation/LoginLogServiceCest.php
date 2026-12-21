<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Model\Entity\UserLoginEntity;
use App\Model\Enum\LoginMethod;
use App\Service\GeoIpService;
use App\Service\LoginLogService;
use App\Service\SystemClock;
use ArrayObject;
use Codeception\Stub;
use Exception;
use Nette\Http\IRequest;
use Tests\Support\MutationTester;
use Tracy\ILogger;

/**
 * What a recorded sign in holds, column by column (LoginLogService): the address and the place, the browser, its version and the
 * system the User-Agent says, the header itself, and the cuts to the length of the columns (1024 for the header, 64 for the
 * browser, its version and the system). The request and the geolocation are stubs, the database is real.
 *
 * Target: app/Service/LoginLogService.php
 * Missed because: only the existence of a row was asserted, every boundary of a cut (1024 / 64) could move
 * Found: 2026-12-17 by `make infection`
 */
class LoginLogServiceCest
{
    private const string FIREFOX = 'Mozilla/5.0 (X11; Linux x86_64; rv:121.0) Gecko/20100101 Firefox/121.0';

    public function aSignInHoldsTheAddressThePlaceAndTheClient(MutationTester $I) : void
    {
        $user = $I->createUser('inlogsvc');

        $this->service($I, '203.0.113.9', self::FIREFOX)->record($user->id, LoginMethod::RememberMe);

        $login = $this->only($I, $user->id);
        $I->assertSame(LoginMethod::RememberMe, $login->method);
        $I->assertSame('203.0.113.9', $login->ipAddress);
        $I->assertSame('CZ', $login->countryCode);
        $I->assertSame('Brno', $login->city);
        $I->assertSame(self::FIREFOX, $login->userAgent);
        $I->assertSame('Firefox', $login->browser);
        $I->assertSame('121.0', $login->browserVersion);
        $I->assertSame('Linux', $login->platform);
    }

    public function aRequestWithoutUserAgentIsStillRecordedWithoutTheClient(MutationTester $I) : void
    {
        $headers = [null, ''];

        foreach ($headers as $header) {
            $user = $I->createUser('inlognoagent');

            $this->service($I, '203.0.113.10', $header)->record($user->id, LoginMethod::Password);

            $login = $this->only($I, $user->id);
            $I->assertSame('203.0.113.10', $login->ipAddress);
            $I->assertNull($login->userAgent, 'An empty User-Agent was stored.');
            $I->assertNull($login->browser);
            $I->assertNull($login->browserVersion);
            $I->assertNull($login->platform);
        }
    }

    public function aRequestWithoutRemoteAddressIsRecordedAsTheUnspecifiedOneWithoutPlace(MutationTester $I) : void
    {
        $user = $I->createUser('inlognoip');
        $calls = new ArrayObject();

        $this->service($I, null, self::FIREFOX, $calls)->record($user->id, LoginMethod::Password);

        $login = $this->only($I, $user->id);
        $I->assertSame('0.0.0.0', $login->ipAddress);
        $I->assertNull($login->countryCode);
        $I->assertNull($login->city);
        $I->assertCount(0, $calls, 'A place was asked for an address that does not exist.');
    }

    public function theUserAgentIsCutToTheLengthOfItsColumn(MutationTester $I) : void
    {
        $exact = self::FIREFOX . str_repeat('x', 1024 - strlen(self::FIREFOX));
        $tooLong = $exact . 'tail-that-does-not-fit';
        $first = $I->createUser('inlogagentexact');
        $second = $I->createUser('inlogagentlong');

        $this->service($I, '203.0.113.11', $exact)->record($first->id, LoginMethod::Password);
        $this->service($I, '203.0.113.11', $tooLong)->record($second->id, LoginMethod::Password);

        $I->assertSame($exact, $this->only($I, $first->id)->userAgent, 'A header that fits was cut.');
        $I->assertSame($exact, $this->only($I, $second->id)->userAgent, 'A header that does not fit was not cut at its first 1024 characters.');
    }

    public function theBrowserVersionIsCutToTheLengthOfItsColumn(MutationTester $I) : void
    {
        $fits = str_repeat('1', 64);
        $first = $I->createUser('inlogverexact');
        $second = $I->createUser('inlogverlong');

        $this->service($I, '203.0.113.12', 'Mozilla/5.0 Firefox/' . $fits)->record($first->id, LoginMethod::Password);
        $this->service($I, '203.0.113.12', 'Mozilla/5.0 Firefox/' . $fits . '99')->record($second->id, LoginMethod::Password);

        $I->assertSame($fits, $this->only($I, $first->id)->browserVersion, 'A version that fits was cut.');
        $I->assertSame($fits, $this->only($I, $second->id)->browserVersion, 'A version that does not fit was not cut at its first 64 characters.');
    }

    public function aFailureOfTheRecordIsLoggedAndNeverStopsTheSignIn(MutationTester $I) : void
    {
        $user = $I->createUser('inlogfail');
        $logged = new ArrayObject();
        $geoIp = Stub::makeEmpty(
            GeoIpService::class,
            [
                'getInfo' => static function () : array {
                    throw new Exception('the geolocation is down');
                },
            ],
        );

        $this->service($I, '203.0.113.13', self::FIREFOX, null, $geoIp, $logged)->record($user->id, LoginMethod::Password);
        $this->service($I, '203.0.113.13', self::FIREFOX)->record(0, LoginMethod::Password);

        $I->assertCount(1, $logged, 'The failure was not logged.');
        $I->assertSame(0, $I->em()->getRepository(UserLoginEntity::class)->count(['user' => $user->id]));
        $I->assertCount(
            0,
            $I->em()->getRepository(UserLoginEntity::class)->findBy(['ipAddress' => '203.0.113.13']),
            'A sign in of a user that does not exist was saved.'
        );
    }

    /**
     * @param ArrayObject<int, mixed>|null $geoCalls records the addresses a place was asked for
     * @param ArrayObject<int, mixed>|null $logged records what was logged
     */
    private function service(
        MutationTester $I,
        ?string $ip,
        ?string $userAgent,
        ?ArrayObject $geoCalls = null,
        ?GeoIpService $geoIp = null,
        ?ArrayObject $logged = null,
    ) : LoginLogService
    {
        $geoCalls ??= new ArrayObject();
        $logged ??= new ArrayObject();

        return new LoginLogService(
            $I->em(),
            Stub::makeEmpty(
                IRequest::class,
                [
                    'getRemoteAddress' => $ip,
                    'getHeader' => $userAgent,
                ],
            ),
            $geoIp ?? Stub::makeEmpty(
                GeoIpService::class,
                [
                    'getInfo' => static function (string $address) use ($geoCalls) : array {
                        $geoCalls->append($address);

                        return [
                            'country' => 'CZ',
                            'city' => 'Brno',
                        ];
                    },
                ],
            ),
            Stub::makeEmpty(
                ILogger::class,
                [
                    'log' => static function (mixed $value) use ($logged) : void {
                        $logged->append($value);
                    },
                ],
            ),
            new SystemClock(),
        );
    }

    private function only(MutationTester $I, int $userId) : UserLoginEntity
    {
        $I->em()->clear();
        $logins = $I->em()->getRepository(UserLoginEntity::class)->findBy(['user' => $userId]);
        $I->assertCount(1, $logins, 'The sign in was not recorded exactly once.');

        return $logins[0];
    }
}
