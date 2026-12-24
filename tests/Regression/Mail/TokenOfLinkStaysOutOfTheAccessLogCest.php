<?php declare(strict_types=1);

namespace Tests\Regression\Mail;

use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Nette\Utils\FileSystem;
use Nette\Utils\Strings;
use Tests\Support\RegressionTester;

/**
 * The access log of Apache holds no token of a link sent by e-mail.
 *
 * Symptom: the log of the web container had the whole activation / reset / confirmation link with its valid token, in the request line
 * and in the Referer of the requests that followed.
 * Cause: the `combined` format of Apache writes both with their query string.
 * Fix: .docker/web/config/apache-secrets-out-of-logs.conf - such a request is logged without the query strings; both images use it.
 * Found: 2026-12-24.
 * Fails without the fix: the configuration and its lines in the Dockerfiles are not there. Apache itself is not run by the test, its
 * log was read by hand after the fix.
 */
class TokenOfLinkStaysOutOfTheAccessLogCest
{
    private const string CONFIG = '/.docker/web/config/apache-secrets-out-of-logs.conf';

    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('images')]
    public function theImageLogsSuchRequestsWithoutTheQueryString(RegressionTester $I, Example $example) : void
    {
        $dockerfile = $example[0];
        assert(is_string($dockerfile));
        $content = FileSystem::read(dirname(__DIR__, 3) . '/.docker/web/' . $dockerfile);

        $I->assertStringContainsString('COPY ./.docker/web/config/apache-secrets-out-of-logs.conf', $content);
        $I->assertStringContainsString('RUN a2enconf zz-secrets-out-of-logs', $content);
        $I->assertStringContainsString('access.log combined env=!secret_in_log', $content);
        $I->assertStringContainsString('access.log without_query env=secret_in_log', $content);
    }

    public function neitherTheRequestNorTheRefererIsWrittenWithItsQueryString(RegressionTester $I) : void
    {
        $config = FileSystem::read(dirname(__DIR__, 3) . self::CONFIG);
        $format = Strings::match($config, '~^LogFormat .+ without_query$~m');
        $I->assertNotNull($format);

        $I->assertStringContainsString('%{request_without_query}e', $format[0]);
        $I->assertStringContainsString('%{referer_without_query}e', $format[0]);
        $I->assertNull(Strings::match($format[0], '~%r|%q|%\{Referer\}i~'), 'The format writes a query string.');
        $I->assertNull(Strings::match($config, '~^ErrorLogFormat .*Referer~m'), 'The error log appends the Referer.');
    }

    /**
     * The expressions of the file, run over the values Apache would give them.
     *
     * @param Example<int, string|bool> $example
     */
    #[DataProvider('queries')]
    public function theRequestWithSecretIsRecognised(RegressionTester $I, Example $example) : void
    {
        [$query, $secret] = [$example[0], $example[1]];
        assert(is_string($query) && is_bool($secret));
        $config = FileSystem::read(dirname(__DIR__, 3) . self::CONFIG);
        $expressions = Strings::matchAll($config, '~^SetEnvIfExpr "%\{(QUERY_STRING|HTTP_REFERER)\} =\~ m#(.+)#" secret_in_log$~m');
        $I->assertCount(2, $expressions);
        $values = [
            'QUERY_STRING' => $query,
            'HTTP_REFERER' => 'https://example.com/page?' . $query,
        ];

        foreach ($expressions as $expression) {
            $I->assertSame($secret, Strings::match($values[$expression[1]], '#' . $expression[2] . '#') !== null, $expression[1]);
        }
    }

    /**
     * @return list<list<string>>
     */
    protected function images() : array
    {
        return [['Dockerfile'], ['prod.Dockerfile']];
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    protected function queries() : array
    {
        $token = str_repeat('0a1b2c3d', 8);

        return [
            'activation or confirmation' => ['userId=1&key=' . $token, true],
            'password reset' => ['userId=1&forgetKey=' . $token, true],
            'a mangled token' => ['userId=1&key=abc', true],
            'a token under another name' => ['other=' . $token, true],
            'a language' => ['locale=en', false],
            'a grid' => ['grid-page=2&monkey=1', false],
        ];
    }
}
