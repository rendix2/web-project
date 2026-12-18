<?php declare(strict_types=1);

namespace Tests\Functional;

use Nette\Http\Session;
use Redis;
use Tests\Support\FunctionalTester;

/**
 * A session in Redis (the native handler of the PHP extension `redis`, `session: saveHandler: redis` in config/common.neon) lives as long as
 * `session.expiration`: Nette sets session.gc_maxlifetime from it, otherwise php.ini's 24 minutes would log everybody out long before.
 */
class SessionLifetimeCest
{
    private const int EXPIRATION = 14 * 24 * 60 * 60;

    public function theSessionInRedisLivesAsLongAsTheConfiguredExpiration(FunctionalTester $I) : void
    {
        $I->loginAs(FunctionalTester::ROLE_ADMIN);

        $id = $I->grabCookie($I->grabService(Session::class)->getName());
        $I->assertIsString($id);

        // `savePath` of config/common.neon: database 1, the handler prefixes the key
        $client = new Redis();
        $client->connect('web-project-redis');
        $client->select(1);

        $ttl = $client->ttl('PHPREDIS_SESSION:' . $id);
        $I->assertGreaterThan(self::EXPIRATION - 60, $ttl);
        $I->assertLessThanOrEqual(self::EXPIRATION, $ttl);
    }
}
