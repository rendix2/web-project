<?php declare(strict_types=1);

namespace Tests\Security\Secrets;

use Codeception\Attribute\Group;
use Codeception\Util\Locator;
use Tests\Support\SecurityTester;

/**
 * A secret is shown once and kept only as a hash: the token of a link sent by e-mail is in the mail and nowhere else (not in the tables
 * that wait for it, not in a log file), and the password a person types is in no log file. The files of `log/` are read as a whole:
 * a new place that logs a request or a form cannot leak without this test noticing.
 */
// serial: the requests of a new password are limited per IP (`make test-parallel`), the test makes one from the shared IP
#[Group('serial')]
class SecretsStayOutOfLogsAndTablesCest
{
    private const string PASSWORD = 'Typed-Secret-Passw0rd-Marker';

    public function _before(SecurityTester $I) : void
    {
        $I->em()->getConnection()->executeStatement("DELETE FROM user_password_request_attempt WHERE ip_address = '127.0.0.1'::inet");
    }

    public function _after(SecurityTester $I) : void
    {
        $I->em()->getConnection()->executeStatement("DELETE FROM user_password_request_attempt WHERE ip_address = '127.0.0.1'::inet");
    }

    public function theTokenOfPasswordResetLinkIsOnlyInTheMail(SecurityTester $I) : void
    {
        $user = $I->createUser('secreset');

        $I->amOnPage('/web.user.forget-password.request/');
        $I->submitForm(Locator::find('form', ['id' => 'frm-requestForm']), ['email' => $user->email]);
        $token = $I->mailSecret($I->sentMail($user->email));
        $I->assertNotSame('', $token, 'The mail has no link with a token.');

        $I->assertSame([], $this->filesContaining($token), 'The token of the link is in a log file.');
        $I->assertSame([], $this->tablesContaining($I, $token), 'The token of the link is stored as it was sent.');
    }

    public function typedPasswordIsInNoLogAndNoTable(SecurityTester $I) : void
    {
        $user = $I->createUser('secpass');

        $I->amOnPage('/web.user.login/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-loginForm']),
            [
                'username' => $user->username,
                'password' => self::PASSWORD,
            ],
        );

        $I->assertSame([], $this->filesContaining(self::PASSWORD), 'The typed password is in a log file.');
        $I->assertSame([], $this->tablesContaining($I, self::PASSWORD), 'The typed password is in a table.');
    }

    /**
     * @return list<string> the log files that contain the text
     */
    private function filesContaining(string $text) : array
    {
        $found = [];
        $root = dirname(__DIR__, 3);
        $files = array_merge($this->glob($root . '/log/*/*'), $this->glob($root . '/log/*'));

        foreach ($files as $file) {
            if (is_file($file) && str_contains((string) file_get_contents($file), $text)) {
                $found[] = $file;
            }
        }

        return $found;
    }

    /**
     * @return list<string>
     */
    private function glob(string $pattern) : array
    {
        return glob($pattern);
    }

    /**
     * @return list<string> the tables with a row that contains the text in any column
     */
    private function tablesContaining(SecurityTester $I, string $text) : array
    {
        $connection = $I->em()->getConnection();
        $found = [];

        $tables = [
            'user_password_request',
            'user_activation',
            'user_email_change_request',
            'user_auto_login',
            'mail',
            'users',
            'user_password',
            'user_login_attempt',
            'form_attempt',
        ];

        foreach ($tables as $table) {
            foreach ($connection->createQueryBuilder()->select('t.*')->from($table, 't')->executeQuery()->fetchAllAssociative() as $row) {
                if (str_contains(implode('|', array_map(static fn (mixed $value) : string => is_scalar($value) ? (string) $value : '', $row)), $text)) {
                    $found[] = $table;
                }
            }
        }

        return $found;
    }
}
