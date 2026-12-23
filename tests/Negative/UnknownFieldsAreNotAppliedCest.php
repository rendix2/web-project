<?php declare(strict_types=1);

namespace Tests\Negative;

use App\Model\Entity\UserEntity;
use Codeception\Util\Locator;
use Tests\Support\NegativeTester;

/**
 * A VALID form with fields it never asked for (mass assignment): the profile form sets the name and the surname and nothing else, so
 * `isActive`, `roles`, `username`, `email`, `password` or `id` in the same request change nothing. The answer is the normal one.
 */
class UnknownFieldsAreNotAppliedCest
{
    public function theProfileFormChangesOnlyItsOwnFields(NegativeTester $I) : void
    {
        $user = $I->createUser('negmass');
        $I->login($user->username, NegativeTester::PASSWORD);
        $I->amOnPage('/web.user.edit/');
        $action = $I->grabAttributeFrom(Locator::find('form', ['id' => 'frm-editForm']), 'action');
        $I->assertIsString($action);
        $before = $this->account($I, $user->id);

        $I->sendAjaxPostRequest(
            $action,
            [
                '_do' => 'editForm-submit',
                'name' => 'Changed',
                'surname' => 'Person',
                'language' => (string) $user->language->id,
                'isActive' => '0',
                'roles' => ['1', '2'],
                'username' => 'hijacked' . $user->id,
                'email' => 'hijacked@example.com',
                'password' => 'Hijacked-Passw0rd-1',
                'id' => '1',
                'uuid' => '00000000-0000-0000-0000-000000000000',
            ],
        );

        $after = $this->account($I, $user->id);

        $I->assertSame('Changed', $after['name'], 'The form did not save its own fields.');
        $I->assertSame('Person', $after['surname']);
        unset($before['name'], $before['surname'], $before['updated_at'], $after['name'], $after['surname'], $after['updated_at']);
        $I->assertSame($before, $after, 'A field the form never asked for changed the account.');
        $I->assertSame($user->id, $I->reload(UserEntity::class, $user->id)?->id);
    }

    /**
     * @return array<string, mixed>
     */
    private function account(NegativeTester $I, int $id) : array
    {
        $I->em()->clear();
        $row = $I->em()
            ->getConnection()
            ->createQueryBuilder()
            ->select('*')
            ->from('users')
            ->where('id = :id')
            ->setParameter(
                'id',
                $id
            )
            ->executeQuery()
            ->fetchAssociative();
        $I->assertIsArray($row);

        $roles = $I->em()
            ->getConnection()
            ->createQueryBuilder()
            ->select('role_id')
            ->from('user_role')
            ->where('user_id = :id')
            ->setParameter(
                'id',
                $id
            )
            ->executeQuery()
            ->fetchFirstColumn();

        return $row + ['roles' => $roles];
    }
}
