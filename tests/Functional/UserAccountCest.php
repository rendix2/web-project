<?php declare(strict_types=1);

namespace Tests\Functional;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserActivationEntity;
use App\Model\Entity\UserEntity;
use Codeception\Util\Locator;
use DateTimeImmutable;
use Nette\Security\Passwords;
use Tests\Support\Data\DefaultLanguage;
use Tests\Support\FunctionalTester;

/**
 * Account activation and the change-password/change-email forms. Covers the bugs found/fixed
 * 2026-09-29: ChangePasswordPresenter checked isLoggedIn() only in renderDefault(), which Nette
 * calls AFTER form-signal handling (Presenter::run() processes the signal, i.e. the form's
 * onSuccess, before rendering) - the check never actually blocked a direct form submission, it
 * only skipped showing the page. Also: account activation showed the literal untranslated string
 * "success" as its flash message (no translation key ever existed for it).
 */
class UserAccountCest
{
    private const string PASSWORD = 'Abcdefgh1234!x';

    public function changingPasswordWithoutBeingLoggedInAsksForTheLogin(FunctionalTester $I) : void
    {
        $I->amOnPage('/web.user.change-password/');
        $I->seeInCurrentUrl('/web.user.login/');
    }

    public function changingEmailWithoutBeingLoggedInAsksForTheLogin(FunctionalTester $I) : void
    {
        $I->amOnPage('/web.user.change-email/');
        $I->seeInCurrentUrl('/web.user.login/');
    }

    public function activatingWithValidKeyActivatesTheAccountAndShowsTheTranslatedMessage(FunctionalTester $I) : void
    {
        /** @var EntityManagerDecorator $em */
        $em = $I->grabService(EntityManagerDecorator::class);
        $passwords = $I->grabService(Passwords::class);

        $tag = 'activate' . random_int(100000, 999999);

        $userEntity = new UserEntity(new DateTimeImmutable());
        $userEntity->language = new DefaultLanguage()->of($em);
        $userEntity->name = 'Activation';
        $userEntity->surname = 'Test';
        $userEntity->username = $tag;
        $userEntity->email = $tag . '@example.com';
        $userEntity->password = $passwords->hash(self::PASSWORD);
        $userEntity->isActive = false;

        $em->persist($userEntity);
        $em->flush();
        $I->trackCreatedEntity(UserEntity::class, $userEntity->id);

        $activationEntity = new UserActivationEntity(new DateTimeImmutable());
        $activationEntity->user = $userEntity;
        $key = 'functional-test-activation-key-' . $tag;
        $activationEntity->activationKeyHash = hash('sha256', $key);

        $em->persist($activationEntity);
        $em->flush();

        // a mail scanner opens every link: that alone activates nothing
        $I->amOnPage('/web.user.activation/?userId=' . $userEntity->id . '&key=' . $key);
        $I->seeResponseCodeIs(200);
        $I->seeElement(Locator::find('form', ['id' => 'frm-activateForm']));
        $I->dontSee('byl úspěšně aktivován');
        $em->clear();
        $I->assertFalse((bool) $em->getRepository(UserEntity::class)->find($userEntity->id)?->isActive, 'Opening the link activated the account.');
        $I->assertNotNull($em->getRepository(UserActivationEntity::class)->find($activationEntity->id), 'Opening the link used the activation.');

        $I->submitForm(Locator::find('form', ['id' => 'frm-activateForm']), ['password' => self::PASSWORD]);
        $I->seeResponseCodeIs(200);
        $I->dontSeeInSource('id="tracy-bs"');
        $I->see('byl úspěšně aktivován');

        $em->clear();
        $I->assertTrue((bool) $em->getRepository(UserEntity::class)->find($userEntity->id)?->isActive);
        $I->assertNull($em->getRepository(UserActivationEntity::class)->find($activationEntity->id));
    }
}
