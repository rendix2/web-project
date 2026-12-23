<?php declare(strict_types=1);

namespace Tests\Regression\Grid;

use App\Core\AutoLoginTokenService;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Entity\UserEntity;
use Tests\Support\RegressionTester;

/**
 * The quick edit of the list of users does not switch an account off when the "active" select is left on its empty prompt.
 *
 * Symptom: saving a row with the select on "-- select --" DEACTIVATED the account, deleted its "stay logged in" tokens and ended its waiting
 * links; the row only showed a success message.
 * Cause: the select had a prompt and was not required, so the empty choice arrived as `null`, and `(bool) null` is `false` = "not active".
 * Fix: `UI/Admin/User/List/UserDataGrid`: the select is `setRequired()`; an invalid row is treated as a cancel, nothing is saved.
 * Found: 2026-12-18 reading the quick edit before it was moved to `AdminUserUpdateFacade` (a probe test submitted the empty prompt).
 * Fails without the fix: the user is inactive afterwards and the token is gone.
 */
class QuickEditEmptyPromptKeepsTheAccountCest
{
    public function anEmptyChoiceChangesNothing(RegressionTester $I) : void
    {
        $user = $I->createUser('promptkeeps');
        $I->grabService(AutoLoginTokenService::class)->issue($user, '127.0.0.1', null, null);
        $I->loginAsAdmin();
        $I->amOnPage('/admin.user.list/');

        $this->submit($I, $user, 'Changed', '');

        $saved = $I->reload(UserEntity::class, $user->id);
        $I->assertNotNull($saved);
        $I->assertTrue($saved->isActive, 'The empty prompt switched the account off.');
        $I->assertSame(1, $I->em()->getRepository(UserAutoLoginEntity::class)->count(['user' => $user->id]), 'The tokens of the account were deleted.');
        $I->assertNotSame('Changed', $saved->name, 'A row that is not valid was saved.');
    }

    public function anExplicitChoiceStillSaves(RegressionTester $I) : void
    {
        $user = $I->createUser('promptsaves');
        $I->loginAsAdmin();
        $I->amOnPage('/admin.user.list/');

        $this->submit($I, $user, 'Changed', '0');

        $saved = $I->reload(UserEntity::class, $user->id);
        $I->assertNotNull($saved);
        $I->assertFalse($saved->isActive);
        $I->assertSame('Changed', $saved->name);
        $I->assertSame('Name', $saved->surname);
    }

    private function submit(RegressionTester $I, UserEntity $user, string $name, string $isActive) : void
    {
        $I->haveHttpHeader('Sec-Fetch-Site', 'same-origin');
        $I->haveHttpHeader('X-Requested-With', 'XMLHttpRequest');
        $I->sendAjaxPostRequest(
            '/admin.user.list/?do=grid-filter-submit',
            [
                'inline_edit' => [
                    '_id' => (string) $user->uuid,
                    '_primary_where_column' => 'uuid',
                    'name' => $name,
                    'surname' => 'Name',
                    'username' => $user->username,
                    'isActive' => $isActive,
                    'submit' => 'x',
                ],
                'perPage' => '20',
            ],
        );
    }
}
