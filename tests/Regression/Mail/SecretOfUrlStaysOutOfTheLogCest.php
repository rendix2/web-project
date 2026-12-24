<?php declare(strict_types=1);

namespace Tests\Regression\Mail;

use App\Bootstrap;
use App\Core\AutoLoginAuthenticator;
use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use Nette\Utils\Json;
use Nette\Utils\Process;
use Nette\Utils\Random;
use Nette\Utils\Strings;
use Tests\Support\RegressionTester;

/**
 * The line of log/exception.log and the report hold no secret of the URL, also when the request fails before the container is made.
 *
 * Symptom: an exception thrown before the container (a broken config after a deploy) wrote the address of the request with the token of
 * the link.
 * Cause: the names to hide were in `tracy.keysToHide` of a neon file, which Tracy learns when the container is made.
 * Fix: `Bootstrap::HIDDEN_KEYS`, given to Tracy right after `enableTracy()`.
 * Found: 2026-12-24.
 * Fails without the fix: the log of the request without a container has both tokens.
 *
 * Not covered by the names: a token under another name, in the path or in the text of an exception.
 */
class SecretOfUrlStaysOutOfTheLogCest
{
    public function aRequestThatFailsBeforeTheContainerIsLoggedWithoutItsTokens(RegressionTester $I) : void
    {
        $root = dirname(__DIR__, 3);
        $directory = $root . '/temp/tracy-report-' . Random::generate(8);
        FileSystem::createDir($directory);
        $first = Random::generate(64, '0-9a-f');
        $second = Random::generate(64, '0-9a-f');
        // what a request carries in its headers: $_SERVER of the report names them HTTP_..., not as the header
        $inHeaders = [
            'X-Api-Token' => Random::generate(32, '0-9a-f'),
            'Authorization' => 'Bearer ' . Random::generate(32, '0-9a-f'),
            'Cookie' => AutoLoginAuthenticator::COOKIE_NAME . '=' . Random::generate(32, '0-9a-f') . '; PHPSESSID=' . Random::generate(32, '0-9a-f'),
        ];
        // a free port: the one the system gives out to a socket that is closed again
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        assert($socket !== false);
        $address = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        $server = Process::runExecutable(
            PHP_BINARY,
            ['-S', $address, $root . '/tests/Support/Tracy/router-log-exception.php'],
            env: [
                'NETTE_DEBUG' => '0',
                'APP_TEST_DB' => '1',
                'REPORT_DIR' => $directory,
            ] + getenv(),
            directory: $root,
        );

        try {
            $url = 'http://' . $address . '/web.user.forget-password.change/?userId=1&forgetKey=' . $first . '&key=' . $second;
            $answer = false;
            $headers = [];

            foreach ($inHeaders as $name => $value) {
                $headers[] = $name . ': ' . $value;
            }

            $context = stream_context_create(['http' => ['header' => $headers]]);
            $deadline = microtime(true) + 20.0;

            while ($answer === false && microtime(true) < $deadline) {
                // refused until the server listens
                $answer = @file_get_contents($url, context: $context);

                if ($answer === false) {
                    usleep(50000);
                }
            }

            $I->assertIsString($answer, 'The server did not answer.');
            $line = FileSystem::read($directory . '/exception.log');
            $reports = '';

            foreach (Finder::findFiles('exception--*')->in($directory) as $file) {
                $reports .= FileSystem::read($file->getPathname());
            }

            $I->assertStringContainsString('userId=1', $line, 'The line of the log has no address, the test watches nothing.');
            $I->assertNotSame('', $reports);
            $secrets = [$first, $second];

            foreach ($inHeaders as $value) {
                $parts = Strings::split($value, '~[ ;=]+~');
                $secrets[] = $parts[count($parts) - 1];
                // the first cookie of the two
                if (str_contains($value, ';')) {
                    $secrets[] = Strings::split($parts[1], '~;~')[0];
                }
            }

            foreach ($secrets as $secret) {
                $I->assertStringNotContainsString($secret, $line);
                $I->assertStringNotContainsString($secret, $reports, 'secret #' . array_search($secret, $secrets, true));
            }

            $hidden = Json::decode($answer, forceArrays: true);
            assert(is_array($hidden));
            $names = Bootstrap::HIDDEN_KEYS;

            foreach ($names as $name) {
                $I->assertContains($name, $hidden);
            }
        } finally {
            $server->terminate();
            FileSystem::delete($directory);
        }
    }

    public function theCookieOfTheAutomaticLoginIsHidden(RegressionTester $I) : void
    {
        $I->assertContains(AutoLoginAuthenticator::COOKIE_NAME, Bootstrap::HIDDEN_KEYS);
    }
}
