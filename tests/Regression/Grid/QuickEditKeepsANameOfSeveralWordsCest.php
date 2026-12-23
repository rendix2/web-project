<?php declare(strict_types=1);

namespace Tests\Regression\Grid;

use App\Model\Entity\UserEntity;
use Tests\Support\RegressionTester;

/**
 * The quick edit of the list of users leaves a name of several words where it is.
 *
 * Symptom: saving anything in the row (even only "active") turned "Jan Maria" + "Novák" into "Jan" + "Maria Novák".
 * Cause: the row had one field "name surname", and it was split at the first white space on every save.
 * Fix: the row has two fields, `name` and `surname` (decided by the user 2026-12-23): nothing is split.
 * Found: 2026-12-23 in bb, which has the same quick edit.
 * Fails without the fix: the one field is missing in the request, so the row is not saved at all.
 */
class QuickEditKeepsANameOfSeveralWordsCest
{
    public function nameAndSurnameAreSavedAsTheyAreSent(RegressionTester $I) : void
    {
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
                    'name' => 'Jan Maria',
                    'surname' => 'van der Berg',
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
        $I->assertSame('van der Berg', $saved->surname);
    }
}
