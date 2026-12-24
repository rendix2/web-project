<?php declare(strict_types=1);

namespace Tests\Regression\Grid;

use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Nette\Application\BadRequestException;
use Tests\Support\RegressionTester;

/**
 * A quick edit that is not saved (invalid or cancelled) with a forged row id is a 404.
 *
 * Symptom: `inline_edit[_id]=abc` with a missing required field (or with the cancel button) was a 500 (PostgreSQL 22P02), a request
 * without the id a TypeError.
 * Cause: only the submit of a VALID row is checked (`onSubmit`); otherwise the datagrid hands the posted id to `redrawItem()`, which
 * puts it into the query of the grid.
 * Fix: `UI/Grid/SecuredDatagrid::redrawItem()` refuses an id that does not fit the primary key (every grid).
 * Found: 2026-12-24, reported from bb, which has the same grid class.
 * Fails without the fix: the request ends in a DriverException / TypeError instead of the 404.
 */
class MalformedIdOfAnInvalidQuickEditIsNotFoundCest
{
    /**
     * @param Example<int, string|null> $example
     */
    #[DataProvider('requests')]
    public function theForgedRowIsNotFound(RegressionTester $I, Example $example) : void
    {
        [$list, $column, $id, $button] = [$example[0], $example[1], $example[2], $example[3]];
        assert(is_string($list) && is_string($column) && is_string($button));
        // the required field is empty: the row is not valid, so nothing is saved and no `onSubmit` looks at the id
        $row = [
            '_primary_where_column' => $column,
            'name' => '',
            $button => 'x',
        ];

        if (is_string($id)) {
            $row['_id'] = $id;
        }

        $I->loginAsAdmin();
        $I->amOnPage($list);
        $I->haveHttpHeader('Sec-Fetch-Site', 'same-origin');
        $I->haveHttpHeader('X-Requested-With', 'XMLHttpRequest');

        try {
            $I->sendAjaxPostRequest(
                $list . '?do=grid-filter-submit',
                [
                    'inline_edit' => $row,
                    'perPage' => '20',
                ],
            );
        } catch (BadRequestException $exception) {
            $I->assertSame(404, $exception->getCode());

            return;
        }

        $I->fail('The forged row was not refused.');
    }

    /**
     * The page of the grid, the primary key, the posted id (`null` = none) and the pressed button.
     *
     * @return array<string, array{0: string, 1: string, 2: string|null, 3: string}>
     */
    protected function requests() : array
    {
        return [
            'users, a malformed uuid' => ['/admin.user.list/', 'uuid', 'abc', 'submit'],
            'users, cancel' => ['/admin.user.list/', 'uuid', 'abc', 'cancel'],
            'users, no id' => ['/admin.user.list/', 'uuid', null, 'submit'],
            'roles, a word for a number' => ['/admin.role.list/', 'id', 'abc', 'submit'],
            'roles, a number out of range' => ['/admin.role.list/', 'id', '99999999999999999999', 'submit'],
            'roles, cancel' => ['/admin.role.list/', 'id', '1e3', 'cancel'],
        ];
    }
}
