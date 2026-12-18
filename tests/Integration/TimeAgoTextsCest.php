<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Latte\TimeAgoFilter;
use Contributte\Translation\Translator;
use DateTimeImmutable;
use Latte\Loaders\StringLoader;
use Nette\Bridges\ApplicationLatte\TemplateFactory;
use Tests\Support\IntegrationTester;

/**
 * The words and plurals of |timeAgo in every language, and that templates know the filter.
 */
class TimeAgoTextsCest
{
    public function everyLanguageHasItsPlurals(IntegrationTester $I) : void
    {
        $expected = [
            'cs' => ['před dnem', 'před 2 dny', 'před 5 dny', 'za den', 'za 2 dny', 'za 5 dní'],
            'sk' => ['pred dňom', 'pred 2 dňami', 'pred 5 dňami', 'o deň', 'o 2 dni', 'o 5 dní'],
            'en' => ['a day ago', '2 days ago', '5 days ago', 'in a day', 'in 2 days', 'in 5 days'],
        ];
        $translator = $I->grabService(Translator::class);
        $filter = $I->grabService(TimeAgoFilter::class);
        $now = new DateTimeImmutable();

        foreach ($expected as $locale => $texts) {
            $translator->setLocale($locale);
            $said = [];

            $times = ['-1 day', '-2 days', '-5 days', '+1 day', '+2 days', '+5 days'];

            foreach ($times as $time) {
                $said[] = $filter->format($now->modify($time), $now);
            }

            $I->assertSame($texts, $said, $locale);
        }
    }

    public function theTemplatesKnowTheFilter(IntegrationTester $I) : void
    {
        $latte = $I->grabService(TemplateFactory::class)->createTemplate()->getLatte();
        $latte->setLoader(new StringLoader());

        $I->assertSame('před 2 dny', $latte->renderToString('{$time|timeAgo}', ['time' => new DateTimeImmutable('-2 days -1 minute')]));
    }
}
