<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Core\PresenterAccessService;
use Nette\Application\Application;
use Nette\Application\IPresenterFactory;
use Nette\Application\Request;
use Nette\Application\Responses\TextResponse;
use Nette\Application\UI\Presenter;
use Tests\Support\MutationTester;

/**
 * A visitor opens a public page, the guard of the presenters sends them nowhere.
 *
 * Target: app/Core/PresenterAccessService.php
 * Missed because: with the guard turned around every page redirects to the login, which the tests of the pages follow for ever
 * Found: 2026-12-24 by `make infection` (timeouts)
 */
class PresenterAccessServiceCest
{
    public function publicPageOpensForVisitor(MutationTester $I) : void
    {
        $presenter = $I->grabService(IPresenterFactory::class)
            ->createPresenter('Web:Home');
        assert($presenter instanceof Presenter);
        $presenter->autoCanonicalize = false;
        $I->grabService(PresenterAccessService::class)
            ->check($I->grabService(Application::class), $presenter);

        $response = $presenter->run(new Request('Web:Home', 'GET', ['action' => 'default']));

        $I->assertInstanceOf(TextResponse::class, $response);
    }
}
