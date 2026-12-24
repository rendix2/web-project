<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Database\EntityManagerDecorator;
use App\Service\DefaultLanguageService;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Codeception\Stub;
use Contributte\Translation\Translator;
use LogicException;
use Tests\Support\MutationTester;

/**
 * The language of a new account is the default locale of the translator, not just some row of the table of languages.
 *
 * Target: app/Service/DefaultLanguageService.php
 * Missed because: the default locale of the tests is `cs`, the first row of the table, so a query without the locale answered the same
 * Found: 2026-12-24 by `make infection`
 */
class DefaultLanguageServiceCest
{
    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('locales')]
    public function theLanguageOfTheDefaultLocaleIsGiven(MutationTester $I, Example $example) : void
    {
        $locale = $example[0];
        assert(is_string($locale));

        $I->assertSame(
            $locale,
            $this->service($I, $locale)
                ->get()
                ->locale
        );
    }

    public function anUnknownDefaultLocaleIsAnErrorThatNamesIt(MutationTester $I) : void
    {
        $service = $this->service($I, 'de');

        $I->expectThrowable(
            new LogicException('The default language "de" is not in the database.'),
            static fn () => $service->get()
        );
    }

    /**
     * @return list<array{string}>
     */
    protected function locales() : array
    {
        return [['en'], ['sk'], ['cs']];
    }

    private function service(MutationTester $I, string $locale) : DefaultLanguageService
    {
        $translator = Stub::make(
            Translator::class,
            [
                'getDefaultLocale' => $locale,
            ],
        );

        return new DefaultLanguageService($I->grabService(EntityManagerDecorator::class), $translator);
    }
}
