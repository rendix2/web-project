<?php declare(strict_types=1);

namespace Tests\Integration;

use Codeception\Attribute\Group;
use Codeception\Util\Locator;
use Nette\Utils\Random;
use Tests\Support\IntegrationTester;

/**
 * The whole path of a forgotten password as a person walks it: the request form, the link IN THE MAIL (the token is a part of its path,
 * not a `?forgetKey=` of the address the other tests build by hand), the form behind it and the login with the new password. The other
 * tests make the row of the request themselves, so none of them would notice a link that does not open.
 */
// serial: the requests of a new password are limited per IP (`make test-parallel`)
#[Group('serial')]
class ResetLinkFromTheMailCest
{
    public function _before(IntegrationTester $I) : void
    {
        $this->forgetAttempts($I);
    }

    public function _after(IntegrationTester $I) : void
    {
        $this->forgetAttempts($I);
    }

    public function theLinkOfTheMailOpensTheFormAndTheNewPasswordSignsIn(IntegrationTester $I) : void
    {
        $user = $I->createUser('resetpath');

        $I->amOnPage('/web.user.forget-password.request/');
        $I->submitForm(Locator::find('form', ['id' => 'frm-requestForm']), ['email' => $user->email]);

        $mail = $I->sentMail($user->email);
        $found = preg_match('~href="(https?://[^"]*forget-password\.change[^"]*)"~', $mail, $link);
        $I->assertSame(1, $found, 'The mail has no link to the page of the new password.');
        $url = html_entity_decode($link[1]);
        $path = (string) parse_url($url, PHP_URL_PATH);
        $query = parse_url($url, PHP_URL_QUERY);

        $I->amOnPage($path . (is_string($query) ? '?' . $query : ''));
        $I->seeResponseCodeIs(200);
        $I->seeElement(Locator::find('form', ['id' => 'frm-changePasswordForm']));

        $new = 'Reset-' . Random::generate(16, '0-9a-f') . '-Zz9!';
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-changePasswordForm']),
            [
                'password' => $new,
                'password2' => $new,
            ],
        );
        $I->em()->clear();

        $I->amOnPage('/web.user.login/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-loginForm']),
            [
                'username' => $user->username,
                'password' => $new,
            ],
        );
        $I->amOnPage('/web.user.edit/');
        $I->dontSeeInCurrentUrl('/web.user.login/');
    }

    private function forgetAttempts(IntegrationTester $I) : void
    {
        $I->em()->getConnection()->executeStatement("DELETE FROM user_password_request_attempt WHERE ip_address = '127.0.0.1'::inet");
    }
}
