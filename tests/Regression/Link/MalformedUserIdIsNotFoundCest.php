<?php declare(strict_types=1);

namespace Tests\Regression\Link;

use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Nette\Application\BadRequestException;
use Tests\Support\RegressionTester;

/**
 * The link sent by e-mail with a number of the account that is no number of a record is "not found", not a database error.
 *
 * Symptom: `?userId=abc` or `?userId=99999999999999999999` on the activation, new password, confirm e-mail and cancel links was a 500
 * (SQLSTATE 22P02 "invalid input syntax for type bigint", 22003 "out of range").
 * Cause: the text of the address was handed to Doctrine as the id; `ctype_digit()` of the e-mail services does not know the range of BIGINT,
 * the others checked nothing.
 * Fix: `Model/Rule/RecordIdRule::parse()` (a whole positive number that fits BIGINT, else null) in front of every query by a text id.
 * Found: 2026-12-18 by the Negative tests (LinksRefuseWrongSecretsCest).
 * Fails without the fix: the pages answer with a DriverException of PostgreSQL (the test fails with it).
 */
class MalformedUserIdIsNotFoundCest
{
    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('links')]
    public function numberThatIsNoRecordIsRefusedWithoutDatabaseError(RegressionTester $I, Example $example) : void
    {
        $link = $example[0];
        assert(is_string($link));

        $ids = ['abc', '99999999999999999999', '-1', '1.5', '0'];

        foreach ($ids as $id) {
            try {
                $I->amOnPage(str_replace('{id}', rawurlencode($id), $link));
            } catch (BadRequestException $exception) {
                $I->startFollowingRedirects();
                $I->assertLessThan(500, $exception->getCode());
            }

            $I->assertTrue($I->em()->isOpen(), $link . ' with ' . $id . ': a database error was caught.');
        }
    }

    /**
     * @return list<array{string}>
     */
    protected function links() : array
    {
        return [
            ['/web.user.activation/?userId={id}&key=a'],
            ['/web.user.forget-password.change/?userId={id}&forgetKey=a'],
            ['/web.user.confirm-email/?userId={id}&key=a'],
            ['/web.user.cancel-email-change/?userId={id}&key=a'],
        ];
    }
}
