<?php declare(strict_types=1);

namespace Tests\Regression\Service;

use App\Database\EntityManagerDecorator;
use App\Model\Rule\GeoIpRule;
use App\Service\GeoIpService;
use App\Service\SystemClock;
use ArrayObject;
use Codeception\Stub;
use Contributte\Guzzlette\ClientFactory;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use Tests\Support\RegressionTester;
use Tracy\ILogger;

/**
 * A failed lookup of the location of an address is logged through the injected logger.
 *
 * Symptom: GeoIpService logged the failure with the static Debugger::log() - the only static call of our own code in a service:
 * nothing could replace it, so no test saw whether a failure was logged at all, and the rule "no static calls" (AGENTS.md) was broken.
 * Cause: the service had no logger in its constructor.
 * Fix: the constructor takes Tracy\ILogger (autowired), the failure goes to it as a WARNING with the exception itself.
 * Found: 2026-12-18 by `make infection` (a mutant removed the call and no test noticed).
 * Fails without the fix: the old constructor has no logger, so this test cannot build the service; a service that kept the static
 * call leaves the recorder below empty.
 */
class GeoIpLogsThroughTheInjectedLoggerCest
{
    public function aFailedLookupIsLoggedAsWarningWithItsException(RegressionTester $I) : void
    {
        $logged = new ArrayObject();
        $down = new ConnectException('provider down', new Request('GET', 'x'));
        $stack = HandlerStack::create(new MockHandler([$down]));
        $factory = Stub::makeEmpty(
            ClientFactory::class,
            [
                'createClient' => static fn (array $options) : Client => new Client(['handler' => $stack] + $options),
            ],
        );
        $logger = Stub::makeEmpty(
            ILogger::class,
            [
                'log' => static function (mixed $value, string $level) use ($logged) : void {
                    $logged->append([$value, $level]);
                },
            ],
        );
        $service = new GeoIpService($factory, $I->grabService(EntityManagerDecorator::class), $logger, new SystemClock(), new GeoIpRule());

        $answer = $service->getInfo('198.51.100.88');

        $I->assertSame(
            [
                'country' => '??',
                'city' => '??',
            ],
            $answer,
        );
        $I->assertCount(1, $logged, 'The failure was not logged through the injected logger.');
        $I->assertSame([[$down, ILogger::WARNING]], $logged->getArrayCopy());
    }
}
