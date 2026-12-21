<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Entity\MailEntity;
use App\Model\Entity\UserPasswordRequestAttemptEntity;
use App\Model\Entity\UserPasswordRequestEntity;
use App\Model\Enum\MailType;
use App\Model\Enum\PasswordResetRequestResult;
use App\Model\Facade\PasswordResetRequestFacade;
use App\Service\LinkTokenService;
use App\Service\MailLogService;
use App\Service\PasswordResetMailService;
use App\Service\SystemClock;
use App\Service\UserPasswordRequestAttemptCheckService;
use ArrayObject;
use Codeception\Stub;
use RuntimeException;
use Tests\Support\IntegrationTester;
use Tracy\ILogger;

/**
 * PasswordResetRequestFacade: the whole request for a link of the forgotten password. The answer never tells whether an account exists, the old
 * links end with a new request, and a failure of the mail or of its log line is told apart.
 */
class PasswordResetRequestFacadeCest
{
    /** @var list<string> */
    private array $emails;

    public function _before() : void
    {
        $this->emails = [];
    }

    public function _after(IntegrationTester $I) : void
    {
        $I->em()->clear();

        foreach ($this->emails as $email) {
            foreach ($I->em()->getRepository(UserPasswordRequestAttemptEntity::class)->findBy(['email' => strtolower($email)]) as $row) {
                $I->em()->remove($row);
            }

            foreach ($I->em()->getRepository(MailEntity::class)->findBy(['emailTo' => $email]) as $row) {
                $I->em()->remove($row);
            }
        }

        $I->em()->flush();
    }

    public function anUnknownAddressEndsLikeAnyOtherAndSendsNothing(IntegrationTester $I) : void
    {
        $email = $this->address('resetunknown');

        $result = $I->grabService(PasswordResetRequestFacade::class)->request($email, $this->ip());

        $I->assertSame(PasswordResetRequestResult::Handled, $result);
        $I->assertSame(0, $I->countSentMails($email));
        $I->assertSame(
            1,
            $I->em()->getRepository(UserPasswordRequestAttemptEntity::class)->count(['email' => strtolower($email)]),
            'The attempt was not counted.'
        );
        $I->assertSame(0, $I->em()->getRepository(MailEntity::class)->count(['emailTo' => $email]));
    }

    public function aKnownAddressGetsOneLinkThatMatchesTheStoredHash(IntegrationTester $I) : void
    {
        $user = $I->createUser('resetknown');
        $this->emails[] = $user->email;

        // the address is looked up without regard to case
        $result = $I->grabService(PasswordResetRequestFacade::class)->request(strtoupper($user->email), $this->ip());

        $I->assertSame(PasswordResetRequestResult::Handled, $result);
        $I->assertSame(1, $I->countSentMails($user->email));
        $mail = $I->sentMail($user->email);
        $requests = $I->em()->getRepository(UserPasswordRequestEntity::class)->findBy(['user' => $user->id]);
        $I->assertCount(1, $requests);
        $I->assertSame($I->grabService(LinkTokenService::class)->hash($I->mailSecret($mail)), $requests[0]->forgetKeyHash);

        $logged = $I->em()->getRepository(MailEntity::class)->findBy(['emailTo' => $user->email]);
        $I->assertCount(1, $logged);
        $I->assertSame(MailType::PasswordReset, $logged[0]->type);
        $I->assertSame($I->mailSubject($mail), $logged[0]->subject);
        // the recipient is "name surname <address>" (createUser: In Process)
        $I->assertSame('In Process <' . $user->email . '>', $I->mailHeader($mail, 'To'));
    }

    public function aNewRequestEndsTheOldLink(IntegrationTester $I) : void
    {
        $user = $I->createUser('resetagain');
        $this->emails[] = $user->email;
        $facade = $I->grabService(PasswordResetRequestFacade::class);

        $facade->request($user->email, $this->ip());
        $first = $I->grabService(LinkTokenService::class)->hash($I->mailSecret($I->sentMail($user->email)));
        // the loaded collection of the account (the entity manager is NOT cleared): the rows the facade deleted must leave it too
        $I->assertCount(1, $user->passwordRequests);

        $facade->request($user->email, $this->ip());
        $second = $I->grabService(LinkTokenService::class)->hash($I->mailSecret($I->sentMail($user->email)));

        $I->assertNotSame($first, $second);
        $I->assertSame(
            [$second],
            array_map(
                static fn (UserPasswordRequestEntity $request) : string => $request->forgetKeyHash,
                $user->passwordRequests->toArray(),
            ),
            'The collection of the account still holds the deleted request.',
        );

        $I->em()->clear();
        $hashes = array_map(
            static fn (UserPasswordRequestEntity $request) : string => $request->forgetKeyHash,
            $I->em()->getRepository(UserPasswordRequestEntity::class)->findBy(['user' => $user->id]),
        );

        $I->assertSame([$second], $hashes, 'The old link was not ended by the new request.');
    }

    public function aBlockedAddressOrIpGetsNothingAndIsNotCountedAgain(IntegrationTester $I) : void
    {
        $user = $I->createUser('resetblocked');
        $this->emails[] = $user->email;
        $attempts = $I->grabService(UserPasswordRequestAttemptCheckService::class);
        $blockedIp = $this->ip();

        for ($i = 0; $i < 5; $i++) {
            $attempts->logAttempt($this->address('otherforip'), $blockedIp);
            $attempts->logAttempt($user->email, $this->ip());
        }

        $facade = $I->grabService(PasswordResetRequestFacade::class);

        $byIp = $facade->request($user->email, $blockedIp);
        $I->em()->clear();
        $byEmail = $facade->request($user->email, $this->ip());

        $I->assertSame(PasswordResetRequestResult::Handled, $byIp);
        $I->assertSame(PasswordResetRequestResult::Handled, $byEmail);
        $I->assertSame(0, $I->countSentMails($user->email));
        $I->assertSame(0, $I->em()->getRepository(UserPasswordRequestEntity::class)->count(['user' => $user->id]));
        $I->assertSame(
            5,
            $I->em()->getRepository(UserPasswordRequestAttemptEntity::class)->count(['email' => strtolower($user->email)]),
            'A blocked request was counted.'
        );
    }

    public function aMailThatCannotBeSentFailsTheRequestAndIsLogged(IntegrationTester $I) : void
    {
        $user = $I->createUser('resetnomail');
        $this->emails[] = $user->email;
        $messages = new ArrayObject();
        $facade = $this->facadeWith(
            $I,
            Stub::makeEmpty(
                PasswordResetMailService::class,
                [
                    'send' => static function () : string {
                        throw new RuntimeException('smtp is down');
                    },
                ],
            ),
            $I->grabService(MailLogService::class),
            $messages,
        );

        $result = $facade->request($user->email, $this->ip());

        $I->assertSame(PasswordResetRequestResult::Failed, $result);
        $I->assertSame(['smtp is down'], $messages->getArrayCopy());
        $I->assertSame(0, $I->em()->getRepository(MailEntity::class)->count(['emailTo' => $user->email]), 'A mail that was not sent was logged.');
    }

    public function aFailedLogLineDoesNotFailTheRequestWhenTheMailWasSent(IntegrationTester $I) : void
    {
        $user = $I->createUser('resetnolog');
        $this->emails[] = $user->email;
        $messages = new ArrayObject();
        $facade = $this->facadeWith(
            $I,
            $I->grabService(PasswordResetMailService::class),
            Stub::makeEmpty(
                MailLogService::class,
                [
                    'log' => static function () : void {
                        throw new RuntimeException('log is down');
                    },
                ],
            ),
            $messages,
        );

        $result = $facade->request($user->email, $this->ip());

        $I->assertSame(PasswordResetRequestResult::Handled, $result);
        $I->assertSame(1, $I->countSentMails($user->email));
        $I->assertSame(['log is down'], $messages->getArrayCopy());
    }

    /**
     * @param ArrayObject<int, string> $messages the messages of the exceptions the facade logged
     */
    private function facadeWith(
        IntegrationTester $I,
        PasswordResetMailService $mail,
        MailLogService $mailLog,
        ArrayObject $messages,
    ) : PasswordResetRequestFacade
    {
        $logger = Stub::makeEmpty(
            ILogger::class,
            [
                'log' => static function (mixed $value) use ($messages) : void {
                    $messages->append($value instanceof \Throwable ? $value->getMessage() : 'not an exception');
                },
            ],
        );

        return new PasswordResetRequestFacade(
            $I->em(),
            $I->grabService(UserPasswordRequestAttemptCheckService::class),
            $I->grabService(LinkTokenService::class),
            $mail,
            $mailLog,
            $logger,
            new SystemClock(),
        );
    }

    private function address(string $label) : string
    {
        $email = $label . random_int(100000, 999999) . '@example.com';
        $this->emails[] = $email;

        return $email;
    }

    private function ip() : string
    {
        return '198.51.' . random_int(0, 255) . '.' . random_int(1, 254);
    }
}
