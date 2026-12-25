<?php declare(strict_types=1);

namespace Tests\Functional;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\MailEntity;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserLoginAttemptEntity;
use App\Model\Enum\BuiltInRole;
use App\Model\Enum\MailType;
use Codeception\Attribute\Group;
use DateTimeImmutable;
use Nette\Security\Passwords;
use Tests\Support\Data\DefaultLanguage;
use Tests\Support\FunctionalTester;

/**
 * `allowRowsAction()` / `allowRowsInlineEdit()` of the datagrid only decide what the page SHOWS: the signal handlers of the datagrid
 * (`handleActionCallback`, the inline edit submit) never ask them again. The admin user grid hides "delete" on the admin's own row,
 * yet the hand made request `?do=grid-actionCallback&grid-__key=delete&grid-__id=<own uuid>` deleted the account. The grids are
 * `SecuredDatagrid`s (App\UI\Grid), which ask the very same condition on the server before any handler runs. Every "forbidden"
 * case has a twin that is allowed, so the hand made request is known to be well formed.
 */
#[Group('grid')]
class GridRowPermissionsCest
{
    public function _before(FunctionalTester $I) : void
    {
        $I->loginAs(FunctionalTester::ROLE_ADMIN);
    }

    public function anAdminCannotDeleteHimselfBySignal(FunctionalTester $I) : void
    {
        $own = $this->em($I)->getRepository(UserEntity::class)->findOneBy(['username' => 'TestUsername']);

        if ($own === null) {
            $I->fail('The fixture user TestUsername is missing.');
        }

        $I->amOnPage($this->deleteUrl('delete', (string) $own->uuid));

        $I->seeRefused(403, 'delete own account');
        $I->assertTrue($this->userExists($I, (string) $own->uuid), 'The admin deleted his own account by a hand made request.');
    }

    public function anAdminDeletesAnotherUserBySignal(FunctionalTester $I) : void
    {
        $other = $this->createUser($I);

        $I->amOnPage($this->deleteUrl('delete', (string) $other->uuid));

        $I->dontSeeInSource('id="tracy-bs"');
        $I->assertFalse($this->userExists($I, (string) $other->uuid), 'The hand made delete request does not work at all (the test request is wrong).');
    }

    /**
     * Regression: the grid only removed the user, so the sent mails and the attempts that name him by e-mail or username stayed
     * (the deletion of the own account, `AccountDeletionFacade`, always cleaned them).
     */
    public function anAdminDeletesWhatOnlyNamesTheUserToo(FunctionalTester $I) : void
    {
        $other = $this->createUser($I);
        $em = $this->em($I);

        $mail = new MailEntity(new DateTimeImmutable());
        $mail->emailTo = $other->email;
        $mail->subject = 'Hello';
        $mail->type = MailType::Registration;
        $em->persist($mail);

        $attempt = new UserLoginAttemptEntity(new DateTimeImmutable());
        $attempt->username = $other->username;
        $attempt->ipAddress = '203.0.113.7';
        $em->persist($attempt);
        $em->flush();
        $mailId = $mail->id;
        $attemptId = $attempt->id;
        $I->trackCreatedEntity(MailEntity::class, $mailId);
        $I->trackCreatedEntity(UserLoginAttemptEntity::class, $attemptId);

        $I->amOnPage($this->deleteUrl('delete', (string) $other->uuid));

        $I->dontSeeInSource('id="tracy-bs"');
        $em->clear();
        $I->assertNull($em->getRepository(MailEntity::class)->find($mailId), 'The mail sent to the deleted user stayed.');
        $I->assertNull($em->getRepository(UserLoginAttemptEntity::class)->find($attemptId), 'The login attempts of the deleted user stayed.');
    }

    public function anUnknownOrLinkActionIsNotFound(FunctionalTester $I) : void
    {
        $other = $this->createUser($I);

        // "edit" is a link, no callback; "nope" does not exist: the datagrid threw DatagridException (a 500 in production)
        $actions = ['nope', 'edit'];

        foreach ($actions as $action) {
            $I->amOnPage($this->deleteUrl($action, (string) $other->uuid));
            $I->seeRefused(404, 'action ' . $action);
        }

        $I->assertTrue($this->userExists($I, (string) $other->uuid));
    }

    public function theRoleOfTheAdministratorHasNoQuickEdit(FunctionalTester $I) : void
    {
        $admin = $this->em($I)->getRepository(RoleEntity::class)->findOneBy(['name' => BuiltInRole::Admin->value]);
        $I->assertNotNull($admin);
        $url = '/admin.role.list/?' . http_build_query(
            [
                'grid-id' => $admin->id,
                'do' => 'grid-inlineEdit',
            ],
        );
        $I->haveHttpHeader('Sec-Fetch-Site', 'same-origin');
        $I->haveHttpHeader('X-Requested-With', 'XMLHttpRequest');

        $I->sendAjaxGetRequest($url);

        $I->seeRefused(403, 'quick edit of the role Admin');
    }

    private function deleteUrl(string $action, string $id) : string
    {
        return '/admin.user.list/?' . http_build_query(
            [
                'grid-__id' => $id,
                'grid-__key' => $action,
                'do' => 'grid-actionCallback',
            ],
        );
    }

    private function userExists(FunctionalTester $I, string $uuid) : bool
    {
        $em = $this->em($I);
        $em->clear();

        return $em->getRepository(UserEntity::class)->findOneBy(['uuid' => $uuid]) !== null;
    }

    private function createUser(FunctionalTester $I) : UserEntity
    {
        $tag = 'gridperm' . random_int(100000, 999999);
        $em = $this->em($I);

        $user = new UserEntity(new DateTimeImmutable());
        $user->language = new DefaultLanguage()->of($em);
        $user->name = 'Grid';
        $user->surname = 'Permissions';
        $user->username = $tag;
        $user->email = $tag . '@example.com';
        $user->password = $I->grabService(Passwords::class)->hash('Abcdefgh1234!x');
        $user->isActive = true;

        $em->persist($user);
        $em->flush();
        $I->trackCreatedEntity(UserEntity::class, $user->id);

        return $user;
    }

    private function em(FunctionalTester $I) : EntityManagerDecorator
    {
        return $I->grabService(EntityManagerDecorator::class);
    }
}
