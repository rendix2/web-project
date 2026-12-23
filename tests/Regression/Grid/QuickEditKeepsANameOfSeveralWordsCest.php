<?php declare(strict_types=1);

namespace Tests\Regression\Grid;

use App\Model\Entity\UserEntity;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Tests\Support\RegressionTester;

/**
 * The quick edit of the list of users leaves a name of several words where it is.
 *
 * Symptom: saving anything in the row (even only "active") turned "Jan Maria" + "Novák" into "Jan" + "Maria Novák".
 * Cause: the row has one field "name surname", and it was split at the first white space on every save, changed or not.
 * Fix: `Model/Rule/FullNameRule::edited()`: a text with the same words as the stored name and surname keeps both. A really changed name of
 * several words is still split at the first white space; the edit page of the user has two fields.
 * Found: 2026-12-23 in bb, which has the same quick edit.
 * Fails without the fix: the name is "Jan" and the surname "Maria Novák" afterwards.
 */
class QuickEditKeepsANameOfSeveralWordsCest
{
    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('texts')]
    public function anUnchangedTextKeepsBothValues(RegressionTester $I, Example $example) : void
    {
        $text = $example[0];
        assert(is_string($text));

        $user = $I->createUser('twowords');
        $user->name = 'Jan Maria';
        $user->surname = 'Novák';
        $I->em()->flush();

        $I->loginAsAdmin();
        $I->amOnPage('/admin.user.list/');

        $I->haveHttpHeader('Sec-Fetch-Site', 'same-origin');
        $I->haveHttpHeader('X-Requested-With', 'XMLHttpRequest');
        $I->sendAjaxPostRequest(
            '/admin.user.list/?do=grid-filter-submit',
            [
                'inline_edit' => [
                    '_id' => (string) $user->uuid,
                    '_primary_where_column' => 'uuid',
                    'fullName' => $text,
                    'username' => $user->username,
                    'isActive' => '0',
                    'submit' => 'x',
                ],
                'perPage' => '20',
            ],
        );

        $saved = $I->reload(UserEntity::class, $user->id);
        $I->assertNotNull($saved);
        $I->assertFalse($saved->isActive, 'The row was not saved at all.');
        $I->assertSame('Jan Maria', $saved->name);
        $I->assertSame('Novák', $saved->surname);
    }

    /**
     * @return list<list<string>>
     */
    protected function texts() : array
    {
        return [['Jan Maria Novák'], ['  Jan  Maria Novák ']];
    }
}
