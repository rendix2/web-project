<?php declare(strict_types=1);

namespace Tests\Functional;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Tests\Support\FunctionalTester;

/**
 * From alfred (PagesAreCleanCest): a page that answers 200 can still be broken: a Tracy bluescreen shown with a 200, a PHP warning
 * or deprecation printed into the HTML, a Latte tag that was not rendered, a missing title, a page without exactly one `<h1>` and
 * a line in the exception log. Every page is opened as the administrator and checked for all of these, not for the status alone
 * (`WebPagesSmokeCest` checks the status for every role). GETs only, nothing is changed.
 *
 * @package Tests\Functional
 */
class PagesAreCleanCest
{
    private const array PAGES = [
        '/',
        '/web.user.login/',
        '/web.user.registration/',
        '/web.user.resend-activation/',
        '/web.user.forget-password.request/',
        '/web.user.view/default/{user}',
        '/web.user.edit/',
        '/web.user.change-password/',
        '/web.user.change-email/',
        '/web.user.delete-account/',
        '/web.user.login-history/',
        '/web.user.devices/',
        '/admin.user.list/',
        '/admin.user.create/',
        '/admin.user.edit/default/{user}',
        '/admin.login-history.list/',
        '/admin.role.list/',
        '/admin.role.create/',
        '/admin.role.edit/default/{role}',
    ];

    private int $logSize;

    public function _before(FunctionalTester $I) : void
    {
        $this->logSize = $this->sizeOfTheLogs();
    }

    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('pagesProvider')]
    public function pageIsClean(FunctionalTester $I, Example $example) : void
    {
        $url = $example[0];
        assert(is_string($url));

        $I->loginAs(FunctionalTester::ROLE_ADMIN);
        $I->amOnPage($this->resolve($I, $url));

        $I->seePageIsOk($url);

        $source = $I->grabPageSource();
        $I->assertDoesNotMatchRegularExpression(
            '~(?:<b>|\n)\s*(?:Warning|Notice|Deprecated|Fatal error|Parse error)(?:</b>)?:~',
            $source,
            $url . ' prints a PHP message into the page.',
        );
        $I->assertDoesNotMatchRegularExpression(
            '~\{\$|\{\{|\{/?(?:if|foreach|var|include|block)\b~',
            $this->bodyWithoutScripts($source),
            $url . ' shows an unrendered Latte tag.',
        );
        $I->assertMatchesRegularExpression('~<title>\s*\S[^<]*</title>~', $source, $url . ' has no title.');
        $I->assertSame(1, preg_match_all('~<h1\b~', $source), $url . ' has not exactly one <h1>.');
        $I->assertSame($this->logSize, $this->sizeOfTheLogs(), $url . ' wrote to the exception / error log.');
    }

    /**
     * @return array<string, array{0: string}> url
     */
    protected function pagesProvider() : array
    {
        $examples = [];

        foreach (self::PAGES as $url) {
            $examples[$url] = [$url];
        }

        return $examples;
    }

    /**
     * Script blocks hold JSON and templates of the front end with braces of their own.
     */
    private function bodyWithoutScripts(string $source) : string
    {
        return preg_replace('~<script\b.*?</script>~is', '', $source);
    }

    /**
     * The total size of every exception.log / error.log below log/ (the logs of Codeception itself, lint and PHPStan are not the application's).
     */
    private function sizeOfTheLogs() : int
    {
        clearstatcache();
        $size = 0;

        $patterns = ['/exception.log', '/error.log', '/*/exception.log', '/*/error.log'];

        foreach ($patterns as $pattern) {
            foreach (glob(dirname(__DIR__, 2) . '/log' . $pattern) as $file) {
                if (!str_contains($file, '/codeception/') && !str_contains($file, '/lint/') && !str_contains($file, '/phpstan/')) {
                    $size += (int) filesize($file);
                }
            }
        }

        return $size;
    }

    private function resolve(FunctionalTester $I, string $url) : string
    {
        $em = $I->grabService(EntityManagerDecorator::class);

        if (str_contains($url, '{user}')) {
            $user = $em->getRepository(UserEntity::class)->findOneBy(['username' => 'TestUsername']);
            $I->assertNotNull($user, 'The TestUsername user is missing in the database.');
            $url = str_replace('{user}', (string) $user->uuid, $url);
        }

        if (str_contains($url, '{role}')) {
            $role = $em->getRepository(RoleEntity::class)->findOneBy([], ['id' => 'ASC']);
            $I->assertNotNull($role, 'No role in the database.');
            $url = str_replace('{role}', (string) $role->id, $url);
        }

        return $url;
    }
}
