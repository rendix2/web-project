<?php declare(strict_types=1);

namespace Tests\Regression\Account;

use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Codeception\Util\Locator;
use Nette\Application\BadRequestException;
use Tests\Support\RegressionTester;

/**
 * Symptom: the profile of a user with `?uuid=abc` in the address answered 500.
 * Cause: the text went to the query of the uuid column, whose type refuses to convert it.
 * Fix: UserRepository::findOneByUuid() answers "nobody" for a text that is not a uuid; every search by uuid goes through it.
 * Found: 2026-12-25
 * Fails without the fix: ValueNotConvertible instead of the 404.
 */
class AMalformedUuidIsNotFoundCest
{
    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('addresses')]
    public function thePageIsNotFound(RegressionTester $I, Example $example) : void
    {
        $address = $example[0];
        assert(is_string($address));
        $I->amOnPage('/web.user.login/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-loginForm']),
            [
                'username' => 'TestUsername',
                'password' => 'secret',
            ],
        );

        $I->expectThrowable(BadRequestException::class, static fn () : null => $I->amOnPage($address));
    }

    /**
     * @return list<array{string}>
     */
    protected function addresses() : array
    {
        return [
            ['/web.user.view/?uuid=abc'],
            ['/admin.user.edit/?uuid=abc'],
        ];
    }
}
