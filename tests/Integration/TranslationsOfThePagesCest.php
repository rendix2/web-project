<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Entity\RoleEntity;
use Tests\Support\IntegrationTester;

/**
 * Opens every page with a form. The check itself is the module EveryTextIsTranslated; that the other languages have the same keys
 * is checked by Unit/TranslationsAreCompleteCest (one test cannot switch the language: the requests share one container).
 */
class TranslationsOfThePagesCest
{
    public function thePagesOfVisitor(IntegrationTester $I) : void
    {
        $pagesList = ['/web.user.login/', '/web.user.registration/', '/web.user.resend-activation/', '/web.user.forget-password.request/'];

        foreach ($pagesList as $page) {
            $I->amOnPage($page);
            $I->seeResponseCodeIs(200);
        }
    }

    public function thePagesOfAdministrator(IntegrationTester $I) : void
    {
        $user = $I->createUser('intrans');
        $role = $I->em()->getRepository(RoleEntity::class)->findOneBy(['name' => 'Normal']);
        $I->assertNotNull($role);
        $I->loginAsAdmin();

        $pages = [
            '/web.user.edit/',
            '/web.user.change-password/',
            '/web.user.change-email/',
            '/web.user.delete-account/',
            '/web.user.login-history/',
            '/web.user.devices/',
            '/admin.user.list/',
            '/admin.user.create/',
            '/admin.user.edit/default/' . $user->uuid,
            '/admin.login-history.list/',
            '/admin.role.list/',
            '/admin.role.create/',
            '/admin.role.edit/default/' . $role->id,
        ];

        foreach ($pages as $page) {
            $I->amOnPage($page);
            $I->seeResponseCodeIs(200);
        }
    }
}
