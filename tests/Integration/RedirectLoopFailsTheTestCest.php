<?php declare(strict_types=1);

namespace Tests\Integration;

use ArrayObject;
use LogicException;
use Nette\Application\Application;
use Nette\Application\IPresenter;
use Nette\Application\UI\Presenter;
use Tests\Support\IntegrationTester;

/**
 * A page that redirects to itself fails the test (the limit of Helper\AppSteps), it does not hang the run.
 */
class RedirectLoopFailsTheTestCest
{
    public function limitKeepsFollowingOff(IntegrationTester $I) : void
    {
        $I->followRedirects(false);

        $I->limitRedirects();
        $I->amOnPage('/web.user.edit/');

        $I->seeResponseCodeIs(302);
    }

    public function loopOfRedirectsIsFailure(IntegrationTester $I) : void
    {
        // the loop ends by itself after 50 requests, so that without the limit this test fails instead of running for ever
        $requests = new ArrayObject();
        $I->grabService(Application::class)->onPresenter[] = static function (Application $application, IPresenter $presenter) use ($requests) : void {
            assert($presenter instanceof Presenter);
            $presenter->onStartup[] = static function (Presenter $presenter) use ($requests) : void {
                $requests->append(true);

                if ($requests->count() < 50) {
                    $presenter->redirect('this');
                }
            };
        };

        $I->expectThrowable(
            new LogicException('The maximum number (10) of redirections was reached.'),
            static function () use ($I) : void {
                $I->amOnPage('/');
            },
        );
        $I->assertLessThan(50, $requests->count());
    }
}
