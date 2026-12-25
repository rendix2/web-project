<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Core\AutoLoginService;
use App\Core\PresenterAccessService;
use App\Model\Rule\PresenterAccessRule;
use Codeception\Stub;
use Contributte\Translation\Translator;
use Nette\Application\Application;
use Nette\Application\IPresenterFactory;
use Nette\Application\Request;
use Nette\Application\Responses\RedirectResponse;
use Nette\Application\Responses\TextResponse;
use Nette\Application\UI\Presenter;
use stdClass;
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

    public function aSessionEndedByPasswordChangeGoesToTheLoginWithTheReason(MutationTester $I) : void
    {
        $presenter = $I->grabService(IPresenterFactory::class)
            ->createPresenter('Web:Home');
        assert($presenter instanceof Presenter);
        $presenter->autoCanonicalize = false;
        $service = new PresenterAccessService(
            Stub::make(AutoLoginService::class, ['pullPasswordChangedNotice' => true]),
            $I->grabService(Translator::class),
            $I->grabService(PresenterAccessRule::class),
        );
        $service->check($I->grabService(Application::class), $presenter);

        $response = $presenter->run(new Request('Web:Home', 'GET', ['action' => 'default']));

        $I->assertInstanceOf(RedirectResponse::class, $response);
        $I->assertStringContainsString('login', $response->getUrl());
        $flashes = $presenter->getTemplate()->flashes ?? $presenter->getFlashSession()->get('flash');
        $I->assertIsArray($flashes);
        $messages = [];

        foreach ($flashes as $flash) {
            $I->assertInstanceOf(stdClass::class, $flash);
            $messages[] = $flash->message;
        }

        $I->assertEquals([$I->grabService(Translator::class)->translate('web-menu.signedOutPasswordChanged')], $messages);
    }
}
