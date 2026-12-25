<?php declare(strict_types=1);

namespace Tests\Unit;

use App\DI\ServicesExtension;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Nette\DI\Compiler;
use Nette\InvalidStateException;
use Tests\Support\UnitTester;

/**
 * The links of the mails are built from `env.url` (Regression/Mail/LinksOfMailsDoNotFollowTheHostHeaderCest): without a real
 * address the container is not made at all.
 */
class TheApplicationNeedsItsAddressCest
{
    /**
     * @param Example<int, mixed> $example
     */
    #[DataProvider('addresses')]
    public function theContainerIsRefused(UnitTester $I, Example $example) : void
    {
        $compiler = new Compiler();
        $compiler->addExtension('application', new ServicesExtension());
        $compiler->addConfig(['parameters' => ['env' => ['url' => $example[0]]]]);

        $I->expectThrowable(
            new InvalidStateException('The parameter env.url has to be the public address of the application, e.g. https://example.com'),
            static fn () : string => $compiler->compile(),
        );
    }

    /**
     * @return list<array{mixed}>
     */
    protected function addresses() : array
    {
        return [
            [null],
            [''],
            ['localhost'],
            ['CHANGE_ME_PUBLIC_URL'],
            ['ftp://example.com'],
        ];
    }
}
