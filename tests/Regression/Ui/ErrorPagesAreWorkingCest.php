<?php declare(strict_types=1);

namespace Tests\Regression\Ui;

use App\UI\Error\Error4xx\Error4xxPresenter;
use App\UI\Error\Error5xx\Error5xxPresenter;
use Nette\Application\BadRequestException;
use Nette\Application\IPresenterFactory;
use Nette\Application\Request;
use Nette\Application\Responses\TextResponse;
use Nette\Bridges\ApplicationLatte\Template;
use Nette\Neon\Neon;
use Tests\Support\RegressionTester;

/**
 * The error pages of production work and are whole translated pages.
 *
 * Symptom: in production every 404 / 403 was the general 500 page of Tracy ("Cannot load presenter"); later the pages were the English ones of nette/web-project, without a layout.
 * Cause: `errorPresenter: 4xx: Error:Error4xx` maps to `App\UI\Error\Error4xx\Error4xxPresenter`, but both classes were named `ErrorPresenter`; debug mode never forwards, so nothing noticed.
 * Fix: the presenters are named after their mapping; the pages are translated and carry the layout with a way home.
 * Found: 2026-11-18 and 2026-12-08
 * Fails without the fix: the presenters could not be created and the pages would not start with the translated title; not re-run against the old code.
 */
class ErrorPagesAreWorkingCest
{
    /**
     * The names come from config/common.neon itself: in debug mode the ApplicationExtension does not hand them to the application.
     */
    public function theConfiguredErrorPresentersExist(RegressionTester $I) : void
    {
        $config = Neon::decodeFile(dirname(__DIR__, 3) . '/config/common.neon');
        $errorPresenter = is_array($config) && is_array($config['application'] ?? null) ? $config['application']['errorPresenter'] ?? null : null;
        $I->assertSame(
            [
                '4xx' => 'Error:Error4xx',
                '5xx' => 'Error:Error5xx',
            ],
            $errorPresenter,
        );

        $factory = $I->grabService(IPresenterFactory::class);
        $I->assertInstanceOf(Error4xxPresenter::class, $factory->createPresenter('Error:Error4xx'));
        $I->assertInstanceOf(Error5xxPresenter::class, $factory->createPresenter('Error:Error5xx'));
    }

    public function theErrorPageOfTheCodeIsShown(RegressionTester $I) : void
    {
        $page404 = $this->render($I, 404);
        $page418 = $this->render($I, 418);

        $I->assertStringContainsString('404', $page404);
        $I->assertStringContainsString('418', $page418);
        $I->assertNotSame($page404, $page418);
    }

    public function theErrorPageIsWholeTranslatedPageWithWayHome(RegressionTester $I) : void
    {
        $titles = [
            403 => 'Přístup odepřen',
            404 => 'Stránka nenalezena',
            405 => 'Nepovolený požadavek',
            410 => 'Stránka byla odstraněna',
            418 => 'Požadavek nelze zpracovat',
        ];

        foreach ($titles as $code => $title) {
            $page = $this->render($I, $code);

            $I->assertStringStartsWith('<!DOCTYPE html>', $page);
            $I->assertStringContainsString('<title>' . $title . '</title>', $page);
            $I->assertStringContainsString('Zpět na úvod', $page);
            $I->assertStringContainsString('Chyba ' . $code, $page);
            // the HTML text of the attribute, not an XPath: the page has no element with the id "error" (the old error layout had one)
            $I->assertStringNotContainsString('id="error"', $page);
        }
    }

    private function render(RegressionTester $I, int $code) : string
    {
        $presenter = $I->grabService(IPresenterFactory::class)->createPresenter('Error:Error4xx');
        $response = $presenter->run(new Request('Error:Error4xx', Request::Forward, ['exception' => new BadRequestException('Refused', $code)]));

        $I->assertInstanceOf(TextResponse::class, $response);
        $template = $response->getSource();
        $I->assertInstanceOf(Template::class, $template);

        return $template->renderToString();
    }
}
