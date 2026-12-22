<?php declare(strict_types=1);

namespace Tests\Functional;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use Codeception\Util\Locator;
use Tests\Support\FunctionalTester;

/**
 * The navigation of the admin is written by hand in `UI/Admin/@layout.latte` (no menu package): the section of the current page
 * is the `active` link of the navbar (`aria-current="page"`) and the first item of the breadcrumb, translated.
 */
class AdminNavigationCest
{
    public function usersSectionIsActiveOnTheUserList(FunctionalTester $I) : void
    {
        $this->login($I);
        $I->amOnPage('/admin.user.list/');

        $I->seeElement($this->link('users', true, true));
        $I->dontSeeElement($this->link('roles', true));
        $I->see('Uživatelé', $this->link('users'));
        $I->see('Role', $this->link('roles'));
    }

    public function rolesSectionIsActiveOnTheRoleList(FunctionalTester $I) : void
    {
        $this->login($I);
        $I->amOnPage('/admin.role.list/');

        $I->seeElement($this->link('roles', true, true));
        $I->dontSeeElement($this->link('users', true));
    }

    public function usersSectionStaysActiveOnTheEditAndCreatePages(FunctionalTester $I) : void
    {
        $this->login($I);

        /** @var EntityManagerDecorator $em */
        $em = $I->grabService(EntityManagerDecorator::class);
        $user = $em->getRepository(UserEntity::class)->findOneBy(['username' => 'TestUsername']);
        $I->assertNotNull($user);

        $urls = ['/admin.user.edit/default/' . $user->uuid, '/admin.user.create/'];

        foreach ($urls as $url) {
            $I->amOnPage($url);
            $I->seeElement($this->link('users', true));
            $I->dontSeeElement($this->link('roles', true));
        }
    }

    public function rolesSectionStaysActiveOnTheEditAndCreatePages(FunctionalTester $I) : void
    {
        $this->login($I);

        /** @var EntityManagerDecorator $em */
        $em = $I->grabService(EntityManagerDecorator::class);
        $role = $em->getRepository(RoleEntity::class)->findOneBy([], ['id' => 'ASC']);
        $I->assertNotNull($role);

        $urlsList = ['/admin.role.edit/default/' . $role->id, '/admin.role.create/'];

        foreach ($urlsList as $url) {
            $I->amOnPage($url);
            $I->seeElement($this->link('roles', true));
            $I->dontSeeElement($this->link('users', true));
        }
    }

    public function breadcrumbLeadsBackToTheSection(FunctionalTester $I) : void
    {
        $this->login($I);
        $I->amOnPage('/admin.user.create/');

        $I->seeElement(Locator::firstElement('nav[aria-label="breadcrumb"] > ol.breadcrumb > li.breadcrumb-item > a[href="/admin.user.list/"]'));
        $I->seeElement(Locator::firstElement('nav[aria-label="breadcrumb"] > ol.breadcrumb > li.active[aria-current="page"]'));
    }

    public function navigationIsNotRenderedByMenuComponent(FunctionalTester $I) : void
    {
        $this->login($I);
        $I->amOnPage('/admin.user.list/');

        // the markup of the old package template put `active` outside of the class attribute
        $I->dontSeeInSource('class="nav-link" active');
    }

    private function login(FunctionalTester $I) : void
    {
        $I->amOnPage('/web.user.login/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-loginForm']),
            [
                'username' => 'TestUsername',
                'password' => 'secret',
            ],
        );
        $I->seeResponseCodeIs(200);
    }

    /**
     * The link of a section in the navigation of the admin: its address and exactly its classes (`active` only on the current section).
     */
    private function link(string $section, bool $active = false, bool $current = false) : string
    {
        $path = $section === 'users' ? '/admin.user.list/' : '/admin.role.list/';
        $class = $active ? '.active' : '';
        $aria = $current ? '[aria-current="page"]' : '';

        return Locator::firstElement(sprintf('nav#admin-navigation a.nav-link%s%s[href="%s"]', $class, $aria, $path));
    }
}
