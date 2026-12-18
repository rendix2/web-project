<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Core\MailTemplateDirectories;
use App\Database\EntityManagerDecorator;
use App\Model\Entity\MailEntity;
use App\Model\Enum\MailType;
use App\Service\MailLogService;
use App\Service\PasswordChangedMailService;
use ArrayObject;
use Codeception\Stub;
use Contributte\Mailing\IMailBuilderFactory;
use Exception;
use Nette\Localization\Translator;
use Tests\Support\MutationTester;
use Tracy\ILogger;

/**
 * The notice that a password was changed (PasswordChangedMailService): to whom it goes and by what name, its subject, the account
 * it names, the record in the mail log, and that a failure is only logged and never reaches the code that changed the password.
 *
 * Target: app/Service/PasswordChangedMailService.php
 * Missed because: the service had no test of its own: the receiver and its name, the subject, the template parameter and the send were not asserted
 * Found: 2026-12-17 by `make infection`
 */
class PasswordChangedMailServiceCest
{
    public function theOwnerGetsTheNoticeByNameWithTheAccountAndItIsLogged(MutationTester $I) : void
    {
        $user = $I->createUser('inpwmailsvc');
        $user->name = 'Jiří';
        $user->surname = 'Čech';
        $I->em()->flush();

        $I->grabService(PasswordChangedMailService::class)->send($user);

        $mail = $I->sentMail($user->email);
        $I->assertSame('Jiří Čech <' . $user->email . '>', $I->mailHeader($mail, 'To'), 'The notice has no name of the owner (or in a wrong order).');
        $I->assertSame('Heslo k účtu bylo změněno', $I->mailSubject($mail));
        $I->assertStringContainsString('<strong>' . $user->username . '</strong>', $mail, 'The notice does not name the account.');
        $logged = $I->em()->getRepository(MailEntity::class)->findBy(['emailTo' => $user->email]);
        $I->assertCount(1, $logged, 'The notice is not in the mail log exactly once.');
        $I->assertSame(MailType::PasswordChanged, $logged[0]->type);
        $I->assertSame('Heslo k účtu bylo změněno', $logged[0]->subject);
    }

    public function aFailureIsLoggedAndNeverReachesTheCodeThatChangedThePassword(MutationTester $I) : void
    {
        $user = $I->createUser('inpwmailfail');
        $logged = new ArrayObject();
        $failingBuilder = Stub::makeEmpty(
            IMailBuilderFactory::class,
            [
                'create' => static function () : never {
                    throw new Exception('the mailer is down');
                },
            ],
        );

        $this->service($I, $failingBuilder, $I->grabService(Translator::class), $logged)->send($user);

        $I->assertCount(1, $logged, 'The failure was not logged.');
        $I->assertSame([], $I->em()->getRepository(MailEntity::class)->findBy(['emailTo' => $user->email]), 'A notice that was not sent is in the mail log.');
    }

    public function aTranslatorWithoutLocaleSendsNothingAndIsLogged(MutationTester $I) : void
    {
        $user = $I->createUser('inpwmailnolocale');
        $logged = new ArrayObject();

        $this->service($I, $I->grabService(IMailBuilderFactory::class), Stub::makeEmpty(Translator::class), $logged)->send($user);

        $I->assertCount(1, $logged);
        $I->assertSame([], $I->em()->getRepository(MailEntity::class)->findBy(['emailTo' => $user->email]));
    }

    /**
     * @param ArrayObject<int, mixed> $logged records what was logged
     */
    private function service(MutationTester $I, IMailBuilderFactory $builder, Translator $translator, ArrayObject $logged) : PasswordChangedMailService
    {
        return new PasswordChangedMailService(
            $I->grabService(EntityManagerDecorator::class),
            $builder,
            $translator,
            $I->grabService(MailTemplateDirectories::class),
            $I->grabService(MailLogService::class),
            Stub::makeEmpty(
                ILogger::class,
                [
                    'log' => static function (mixed $value) use ($logged) : void {
                        $logged->append($value);
                    },
                ],
            ),
        );
    }
}
