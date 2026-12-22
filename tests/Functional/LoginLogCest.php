<?php declare(strict_types=1);

namespace Tests\Functional;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserLoginEntity;
use App\Model\Enum\LoginMethod;
use Codeception\Util\Locator;
use Tests\Support\FunctionalTester;

/**
 * The record of a sign in over the real web server: the client it came from, and the sign in by the "stay logged in" cookie.
 */
class LoginLogCest
{
    private const string AGENT = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36';

    public function theClientAndTheCookieSignInAreRecorded(FunctionalTester $I) : void
    {
        /** @var EntityManagerDecorator $em */
        $em = $I->grabService(EntityManagerDecorator::class);
        // a user of its own: his records and "stay logged in" tokens are deleted with him
        $user = $I->createPlainUser();

        $I->haveHttpHeader('User-Agent', self::AGENT);
        $I->amOnPage('/web.user.login/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-loginForm']),
            [
                'username' => $user->username,
                'password' => FunctionalTester::PASSWORD,
                'stayLoggedIn' => true,
            ],
        );
        $I->seeResponseCodeIs(200);

        $cookie = $I->grabCookie('autoLogin');
        $I->assertNotNull($cookie);

        // the session is gone, only the cookie stays
        $I->resetCookie('PHPSESSID');
        $I->amOnPage('/web.user.edit/');
        $I->seeInCurrentUrl('/web.user.edit/');

        $em->clear();
        $logins = $em->getRepository(UserLoginEntity::class)->findBy(['user' => $user->id], ['id' => 'ASC']);

        $I->assertSame(
            [LoginMethod::Password, LoginMethod::RememberMe],
            array_map(static fn (UserLoginEntity $login) : LoginMethod => $login->method, $logins)
        );
        $I->assertSame('Chrome', $logins[0]->browser);
        $I->assertSame('140.0.0.0', $logins[0]->browserVersion);
        $I->assertSame('Linux', $logins[0]->platform);
        $I->assertSame(self::AGENT, $logins[0]->userAgent);
        $I->assertSame('Local', $logins[0]->countryCode);
    }
}
