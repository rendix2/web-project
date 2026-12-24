<?php declare(strict_types=1);

namespace Tests\Regression\Account;

use Codeception\Stub;
use Codeception\Util\Locator;
use Contributte\Mailing\IMailBuilderFactory;
use Nette\DI\Container;
use RuntimeException;
use Tests\Support\Logger\CollectingLogger;
use Tests\Support\RegressionTester;
use Tracy\Debugger;
use Tracy\ILogger;

/**
 * Symptom: a change of the e-mail that failed was logged twice (two records and two e-mails of Tracy for one failure).
 * Cause: ChangeEmailPresenter logged through the injected logger and again through the static Debugger::log().
 * Fix: only the injected Tracy\ILogger.
 * Found: 2026-12-24
 * Fails without the fix: the logger gets the failure twice.
 */
class AFailedEmailChangeIsLoggedOnceCest
{
    public function theFailureIsLoggedExactlyOnce(RegressionTester $I) : void
    {
        $user = $I->createUser('mailchangelog');
        $logger = new CollectingLogger();
        $original = Debugger::getLogger();
        $this->replace($I, ILogger::class, $logger);
        $this->replace(
            $I,
            IMailBuilderFactory::class,
            Stub::makeEmpty(
                IMailBuilderFactory::class,
                [
                    'create' => static function () : never {
                        throw new RuntimeException('The mail server is down.');
                    },
                ],
            ),
        );
        // the static logger of Tracy is the same object, so a record made past the injected one is counted too
        Debugger::setLogger($logger);

        try {
            $I->amOnPage('/web.user.login/');
            $I->submitForm(
                Locator::find('form', ['id' => 'frm-loginForm']),
                [
                    'username' => $user->username,
                    'password' => RegressionTester::PASSWORD,
                ],
            );
            $I->amOnPage('/web.user.change-email/');
            $I->submitForm(
                Locator::find('form', ['id' => 'frm-changeEmailForm']),
                [
                    'currentPassword' => RegressionTester::PASSWORD,
                    'email' => 'new-' . $user->email,
                ],
            );
        } finally {
            Debugger::setLogger($original);
        }

        $I->assertSame([ILogger::EXCEPTION . ': The mail server is down.'], $logger->logged());
    }

    /**
     * @param class-string $type
     */
    private function replace(RegressionTester $I, string $type, object $service) : void
    {
        $container = $I->grabService(Container::class);
        $names = $container->findByType($type);
        $I->assertCount(1, $names);
        $container->removeService($names[0]);
        $container->addService($names[0], $service);
    }
}
