<?php declare(strict_types=1);

namespace Tests\Security\Xss;

use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserLoginEntity;
use App\Model\Enum\LoginMethod;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Codeception\Util\Locator;
use DateTimeImmutable;
use Tests\Support\SecurityTester;

/**
 * Text that came from a user is escaped wherever the application prints it. The account, its role and its sign in carry a script, an
 * image with an event handler and quotes that would leave an attribute; every page that shows them is parsed as the browser parses it:
 * no `<script>` with the payload and no element with an `onerror` / `onload` / `onclick` may exist (inside a quoted attribute value `<` is harmless,
 * so the raw string is not compared), and the payload must be on the page at all (the text is shown, not dropped). The Content-Security-Policy
 * is the second wall (no inline script runs), this is the first.
 */
class UserTextIsEscapedCest
{
    private const string SCRIPT = '<script>alert(1)</script>';

    private const string IMAGE = '<img src=x onerror=alert(2)>';

    private const string ATTRIBUTE = '"><svg onload=alert(3)>';

    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('pages')]
    public function aPayloadInTheTextOfAnAccountIsShownAsText(SecurityTester $I, Example $example) : void
    {
        $who = $example[0];
        $page = $example[1];
        assert(is_string($who) && is_string($page));

        $label = 'xss' . random_int(100000, 999999);
        $user = $I->createUser($label);
        $user->name = $label . self::SCRIPT;
        $user->surname = self::IMAGE . self::ATTRIBUTE;
        $role = new RoleEntity(new DateTimeImmutable());
        $role->name = $label . 'role' . self::SCRIPT;
        $role->description = self::IMAGE;
        $user->addRoleEntity($role);

        $login = new UserLoginEntity(new DateTimeImmutable());
        $login->user = $user;
        $login->method = LoginMethod::Password;
        $login->ipAddress = '198.51.100.7';
        $login->city = self::SCRIPT;
        $login->browser = self::IMAGE;
        $login->userAgent = self::ATTRIBUTE;
        $em = $I->em();
        $em->persist($role);
        $em->persist($login);
        $em->flush();

        if ($who === 'admin') {
            $I->loginAsAdmin();
        } elseif ($who === 'owner') {
            $I->login($user->username, SecurityTester::PASSWORD);
        }

        $I->amOnPage(str_replace(['{user}', '{label}'], [$user->uuid->toString(), $label], $page));
        $I->seeResponseCodeIs(200);
        $html = $I->grabPageSource();

        // the payload is on the page at all (a page that does not show it proves nothing)
        $I->assertStringContainsString('alert(', $html, $who . ' ' . $page . ' does not show the text of the account.');

        // the payload must have become text and attribute values, never an element, a handler or a script
        $I->dontSeeElement(
            Locator::combine(
                Locator::find('*', ['onerror']),
                Locator::find('*', ['onload']),
                Locator::find('*', ['onclick']),
                Locator::contains('script', 'alert('),
            ),
        );
    }

    /**
     * the pages: [who looks (admin | owner | visitor), the address; {user} = uuid of the account, {label} = what its username starts with]
     *
     * @return list<array{string, string}>
     */
    protected function pages() : array
    {
        return [
            ['visitor', '/web.user.view/default/{user}'],
            ['owner', '/web.user.view/default/{user}'],
            ['owner', '/web.user.edit/'],
            ['owner', '/web.user.login-history/'],
            ['admin', '/admin.user.list/?grid-filter[username]={label}'],
            ['admin', '/admin.user.edit/default/{user}'],
            ['admin', '/admin.login-history.list/'],
            ['admin', '/admin.role.list/'],
        ];
    }
}
