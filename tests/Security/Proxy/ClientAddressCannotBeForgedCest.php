<?php declare(strict_types=1);

// phpcs:disable SlevomatCodingStandard.Variables.DisallowSuperGlobalVariable -- RequestFactory reads $_SERVER, so a request can be simulated only by setting it

namespace Tests\Security\Proxy;

use Nette\Http\RequestFactory;
use Tests\Support\SecurityTester;

/**
 * The IP address of the client (limits of the sign in, the registration and the password requests, the log of the sign ins) comes from
 * `Nette\Http\Request::getRemoteAddress()`. A header of a proxy is believed only from a proxy that is LISTED (`http: proxy:` in the
 * config of the environment), only in the form that the config names (`proxyHeaders`), and of the chain only the address that the proxy
 * itself put there. Nette Http 3.4.1 fixed the first value of `Forwarded` (spoofable).
 */
class ClientAddressCannotBeForgedCest
{
    private const string PROXY = '10.0.0.5';

    private const string CLIENT = '198.51.100.7';

    private const string FORGED = '203.0.113.99';

    /** @var array<mixed, mixed> */
    private array $server;

    public function _before(SecurityTester $I) : void
    {
        $this->server = $_SERVER;
    }

    public function _after(SecurityTester $I) : void
    {
        $_SERVER = $this->server;
    }

    public function withoutProxyEveryForwardingHeaderIsIgnored(SecurityTester $I) : void
    {
        $this->arrive(
            self::CLIENT,
            [
                'HTTP_X_FORWARDED_FOR' => self::FORGED,
                'HTTP_FORWARDED' => 'for=' . self::FORGED,
            ],
        );

        $I->assertSame(self::CLIENT, new RequestFactory()->fromGlobals()->getRemoteAddress());
    }

    public function aClientThatIsNotTheListedProxyCannotSpeakForOne(SecurityTester $I) : void
    {
        $this->arrive(
            self::CLIENT,
            [
                'HTTP_X_FORWARDED_FOR' => self::FORGED,
                'HTTP_FORWARDED' => 'for=' . self::FORGED,
            ],
        );
        $factory = new RequestFactory();
        $factory->setProxy(self::PROXY);

        $I->assertSame(self::CLIENT, $factory->fromGlobals()->getRemoteAddress());
    }

    public function theListedProxyTellsTheRealClientInForwardedFor(SecurityTester $I) : void
    {
        $this->arrive(self::PROXY, ['HTTP_X_FORWARDED_FOR' => self::CLIENT]);
        $factory = new RequestFactory();
        $factory->setProxy(self::PROXY, forwarded: false, xForwarded: true);

        $I->assertSame(self::CLIENT, $factory->fromGlobals()->getRemoteAddress());
    }

    public function whatTheClientWroteBeforeTheProxyIsNotBelieved(SecurityTester $I) : void
    {
        // the client sent `X-Forwarded-For: <forged>`, the proxy appended the address it saw
        $this->arrive(self::PROXY, ['HTTP_X_FORWARDED_FOR' => self::FORGED . ', ' . self::CLIENT]);
        $factory = new RequestFactory();
        $factory->setProxy(self::PROXY, forwarded: false, xForwarded: true);

        $I->assertSame(self::CLIENT, $factory->fromGlobals()->getRemoteAddress());
    }

    public function theStandardHeaderIsBelievedOnlyWhenTheConfigSaysSo(SecurityTester $I) : void
    {
        $this->arrive(self::PROXY, ['HTTP_FORWARDED' => 'for=' . self::CLIENT]);

        $xOnly = new RequestFactory();
        $xOnly->setProxy(self::PROXY, forwarded: false, xForwarded: true);
        $standard = new RequestFactory();
        $standard->setProxy(self::PROXY, forwarded: true, xForwarded: false);

        // a listed proxy without a header in the believed form: no address at all (the app counts it under 0.0.0.0), never the forged one
        $I->assertNull($xOnly->fromGlobals()->getRemoteAddress());
        $I->assertSame(self::CLIENT, $standard->fromGlobals()->getRemoteAddress());
    }

    public function theStandardHeaderDoesNotLetTheClientChooseItsAddress(SecurityTester $I) : void
    {
        $this->arrive(self::PROXY, ['HTTP_FORWARDED' => 'for=' . self::FORGED . ', for=' . self::CLIENT]);
        $factory = new RequestFactory();
        $factory->setProxy(self::PROXY, forwarded: true, xForwarded: false);

        $I->assertSame(self::CLIENT, $factory->fromGlobals()->getRemoteAddress());
    }

    /**
     * @param array<string, string> $headers
     */
    private function arrive(string $remoteAddress, array $headers) : void
    {
        $_SERVER = array_merge($this->server, ['REMOTE_ADDR' => $remoteAddress], $headers);
        unset($_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_FORWARDED']);
        $_SERVER = array_merge($_SERVER, $headers);
    }
}
