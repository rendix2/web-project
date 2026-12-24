<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Core\AutoLoginAuthenticator;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Tests\Support\IntegrationTester;
use Tracy\Debugger;
use Tracy\Dumper;

/**
 * What Tracy shows or writes to log/ holds no secret under a known name (tracy.keysToHide of config/common.neon): neither the value of a
 * key with such a name nor the parameter of a link in a URL. From bb 2c0571e, with the names of this application.
 */
class TracyHidesSecretsCest
{
    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('keys')]
    public function theValueOfSecretKeyIsNotDumped(IntegrationTester $I, Example $example) : void
    {
        $key = $example[0];
        assert(is_string($key));
        $I->em();

        $dump = Dumper::toText([$key => 'visible-secret-value'], [Dumper::KEYS_TO_HIDE => Debugger::getBlueScreen()->keysToHide]);

        $I->assertStringNotContainsString('visible-secret-value', $dump, $key . ' is shown.');
    }

    public function theCookieOfTheAutomaticLoginIsAmongThem(IntegrationTester $I) : void
    {
        $I->em();

        $I->assertContains(AutoLoginAuthenticator::COOKIE_NAME, Debugger::getBlueScreen()->keysToHide);
    }

    public function theSecretOfLinkIsNotShownInTheUrl(IntegrationTester $I) : void
    {
        $I->em();

        $url = Debugger::getBlueScreen()
            ->hideSensitiveQuery('/web.user.forget-password.change/?userId=1&forgetKey=visible-secret-value&key=other-secret');

        $I->assertStringNotContainsString('visible-secret-value', $url);
        $I->assertStringNotContainsString('other-secret', $url);
        $I->assertStringContainsString('userId=1', $url);
    }

    /**
     * @return list<list<string>>
     */
    protected function keys() : array
    {
        return [
            ['password'],
            ['pass'],
            ['key'],
            ['forgetKey'],
            ['apiKey'],
            ['apiToken'],
            ['token'],
            ['secret'],
            ['x-api-token'],
            ['authcode'],
            ['PHPSESSID'],
            ['passwordFingerprint'],
            ['password2'],
            ['currentPassword'],
            ['activationKey'],
            ['cancelToken'],
            ['autoLogin'],
        ];
    }
}
