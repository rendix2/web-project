<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Core\MailTemplateDirectories;
use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserEmailChangeRequestEntity;
use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Rule\EmailChangeRule;
use App\Model\Rule\ExpiryRule;
use App\Model\Rule\RecordIdRule;
use App\Service\EmailChangeException;
use App\Service\LinkTokenService;
use App\Service\MailLogService;
use App\Service\PendingRequestsService;
use App\Service\UserEmailChangeService;
use ArrayObject;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Codeception\Stub;
use Contributte\Mailing\IMailBuilderFactory;
use Contributte\Mailing\MailBuilder;
use DateTimeImmutable;
use Nette\Localization\Translator;
use Psr\Clock\ClockInterface;
use RuntimeException;
use Tests\Support\Logger\CollectingLogger;
use Tests\Support\MutationTester;
use Tracy\ILogger;

/**
 * The confirmation of a new e-mail: a link that cannot be used (expired, or the address is taken meanwhile) is used up, and the mails
 * of the request have the subject of their translation.
 *
 * Target: app/Service/UserEmailChangeService.php
 * Missed because: nothing asserted that the refused link is REMOVED (a second try would have been refused the same way, but the row stayed)
 * and the exact subject of the mails
 * Found: 2026-12-18 by `make infection`
 */
class UserEmailChangeServiceCest
{
    public function anExpiredLinkIsRefusedAndUsedUp(MutationTester $I) : void
    {
        $user = $I->createUser('echexpired');
        $new = 'echnew' . random_int(100000, 999999) . '@example.com';
        $service = $I->grabService(UserEmailChangeService::class);
        $service->request($user, $new);
        $token = $I->mailSecret($I->sentMail($new));
        $request = $I->em()->getRepository(UserEmailChangeRequestEntity::class)->findOneBy(['user' => $user->id]);
        $I->assertNotNull($request);
        $request->validUntil = new DateTimeImmutable('-1 second');
        $I->em()->flush();

        $reason = $this->refusal($service, (string) $user->id, $token);

        $I->assertSame('invalid', $reason);
        $I->assertSame(0, $I->em()->getRepository(UserEmailChangeRequestEntity::class)->count(['user' => $user->id]), 'The expired request stayed.');
        $I->assertSame($user->email, $I->reload(UserEntity::class, $user->id)?->email);
    }

    public function aLinkForAnAddressTakenMeanwhileIsRefusedAndUsedUp(MutationTester $I) : void
    {
        $user = $I->createUser('echtaken');
        $other = $I->createUser('echowner');
        $service = $I->grabService(UserEmailChangeService::class);
        $service->request($user, $other->email . '.free');
        $token = $I->mailSecret($I->sentMail($other->email . '.free'));
        // somebody registers the address before the link is used
        $other->email .= '.free';
        $I->em()->flush();

        $reason = $this->refusal($service, (string) $user->id, $token);

        $I->assertSame('taken', $reason);
        $I->assertSame(0, $I->em()->getRepository(UserEmailChangeRequestEntity::class)->count(['user' => $user->id]), 'The refused request stayed.');
    }

    public function aMalformedTokenIsRefusedAndTheWaitingRequestStays(MutationTester $I) : void
    {
        $user = $I->createUser('echshape');
        $new = 'echshape' . random_int(100000, 999999) . '@example.com';
        $service = $I->grabService(UserEmailChangeService::class);
        $service->request($user, $new);

        $I->assertSame('invalid', $this->refusal($service, (string) $user->id, 'not-a-token'));
        $I->assertSame('invalid', $this->refusal($service, (string) $user->id, str_repeat('0', 64)));
        $I->assertSame(1, $I->em()->getRepository(UserEmailChangeRequestEntity::class)->count(['user' => $user->id]), 'A wrong token used up the request.');
    }

    public function theMailsHaveTheSubjectOfTheirTranslation(MutationTester $I) : void
    {
        $user = $I->createUser('echsubject');
        $new = 'echsubject' . random_int(100000, 999999) . '@example.com';
        $translator = $I->grabService(Translator::class);

        $I->grabService(UserEmailChangeService::class)->request($user, $new);

        $I->assertSame(
            $translator->translate('web-user-changeEmail.mail.confirm.subject'),
            $I->mailSubject($I->sentMail($new)),
            'The mail to the new address has another subject.'
        );
        $I->assertSame(
            $translator->translate('web-user-changeEmail.mail.requested.subject'),
            $I->mailSubject($I->sentMail($user->email)),
            'The warning to the old address has another subject.'
        );
    }

    public function aConfirmedChangeSavesTheAddressUsesUpTheRequestAndTellsTheOldAddress(MutationTester $I) : void
    {
        $user = $I->createUser('echdone');
        $old = $user->email;
        $new = 'echdone' . random_int(100000, 999999) . '@example.com';
        $service = $I->grabService(UserEmailChangeService::class);
        $service->request($user, $new);
        $token = $I->mailSecret($I->sentMail($new));

        $service->confirm((string) $user->id, $token);

        $I->assertSame($new, $I->reload(UserEntity::class, $user->id)?->email);
        $I->assertSame(0, $I->em()->getRepository(UserEmailChangeRequestEntity::class)->count(['user' => $user->id]), 'The used request stayed.');
        $I->assertSame('invalid', $this->refusal($service, (string) $user->id, $token), 'The link works twice.');
        $told = $I->sentMail($old);
        $translator = $I->grabService(Translator::class);
        $I->assertSame($translator->translate('web-user-changeEmail.mail.changed.subject'), $I->mailSubject($told));
        $I->assertSame('In Process <' . $old . '>', $I->mailHeader($told, 'To'));
        // the user name is also the local part of the address in the To header: only the body of the template proves it was passed
        $I->assertStringContainsString('<strong>' . $user->username . '</strong>', $told, 'The mail does not name the account.');
        $I->assertStringContainsString('<strong>' . $new . '</strong>', $told, 'The mail does not name the new address.');
    }

    public function aNewRequestReplacesTheWaitingOneOfTheSameUser(MutationTester $I) : void
    {
        $user = $I->createUser('echagain');
        $service = $I->grabService(UserEmailChangeService::class);
        $first = 'echfirst' . random_int(100000, 999999) . '@example.com';
        $second = 'echsecond' . random_int(100000, 999999) . '@example.com';
        $service->request($user, $first);
        $firstToken = $I->mailSecret($I->sentMail($first));

        $service->request($user, $second);

        $requests = $I->em()->getRepository(UserEmailChangeRequestEntity::class)->findBy(['user' => $user->id]);
        $I->assertCount(1, $requests);
        $I->assertSame($second, $requests[0]->newEmail);
        $I->assertSame('invalid', $this->refusal($service, (string) $user->id, $firstToken), 'The link of the replaced request still works.');
    }

    public function theTokenOfAnotherUserDoesNotConfirm(MutationTester $I) : void
    {
        $mine = $I->createUser('echmine');
        $other = $I->createUser('echother');
        $service = $I->grabService(UserEmailChangeService::class);
        $newOfOther = 'echother' . random_int(100000, 999999) . '@example.com';
        $service->request($other, $newOfOther);
        $tokenOfOther = $I->mailSecret($I->sentMail($newOfOther));

        $reason = $this->refusal($service, (string) $mine->id, $tokenOfOther);

        $I->assertSame('invalid', $reason);
        $I->assertSame($other->email, $I->reload(UserEntity::class, $other->id)?->email, 'The address of another account was changed.');
    }

    public function anAddressInTheHistoryOfAnotherAccountIsTaken(MutationTester $I) : void
    {
        $user = $I->createUser('echhist');
        $previousOwner = $I->createUser('echprev');
        $service = $I->grabService(UserEmailChangeService::class);
        $address = 'echhist' . random_int(100000, 999999) . '@example.com';
        // the address was once used by another account (it stays in its history), now it is free in the table of the accounts
        $history = new UserEmailEntity(new DateTimeImmutable());
        $history->user = $previousOwner;
        $history->email = $address;
        $I->em()->persist($history);
        $I->em()->flush();
        $service->request($user, $address);
        $token = $I->mailSecret($I->sentMail($address));

        $I->assertSame('taken', $this->refusal($service, (string) $user->id, $token));
    }

    public function theMailsNameThePersonAndTheAccount(MutationTester $I) : void
    {
        $user = $I->createUser('echnames');
        $new = 'echnames' . random_int(100000, 999999) . '@example.com';

        $I->grabService(UserEmailChangeService::class)->request($user, $new);

        $confirm = $I->sentMail($new);
        $requested = $I->sentMail($user->email);
        $I->assertSame('In Process <' . $new . '>', $I->mailHeader($confirm, 'To'));
        $I->assertSame('In Process <' . $user->email . '>', $I->mailHeader($requested, 'To'));
        $I->assertStringContainsString('<strong>' . $user->username . '</strong>', $confirm, 'The mail to the new address does not name the account.');
        $I->assertStringContainsString('<strong>' . $user->username . '</strong>', $requested, 'The warning does not name the account.');
        $I->assertStringContainsString('<strong>' . $new . '</strong>', $requested, 'The warning does not name the new address.');
    }

    public function anAdministratorChangeIsToldToTheOldAddressByName(MutationTester $I) : void
    {
        $user = $I->createUser('echadmin');
        $old = $user->email;
        $user->email = 'echadmin' . random_int(100000, 999999) . '@example.com';
        $I->em()->flush();

        $I->grabService(UserEmailChangeService::class)->tellAboutChangeByAdministrator($user, $old);

        $told = $I->sentMail($old);
        $I->assertSame('In Process <' . $old . '>', $I->mailHeader($told, 'To'));
        $I->assertSame(
            $I->grabService(Translator::class)->translate('web-user-changeEmail.mail.changedByAdmin.subject'),
            $I->mailSubject($told)
        );
        // the whole element: the user name is also the beginning of the address
        $I->assertStringContainsString('<strong>' . $user->username . '</strong>', $told);
        $I->assertStringContainsString('<strong>' . $user->email . '</strong>', $told);
    }

    public function theChangeStaysSavedWhenTheNoticeToTheOldAddressCannotBeSent(MutationTester $I) : void
    {
        $user = $I->createUser('echmailfail');
        $new = 'echmailfail' . random_int(100000, 999999) . '@example.com';
        $service = $I->grabService(UserEmailChangeService::class);
        $service->request($user, $new);
        $token = $I->mailSecret($I->sentMail($new));
        $logger = new CollectingLogger();
        $failing = $this->serviceWithoutMailServer($I, $logger);

        $failing->confirm((string) $user->id, $token);

        // the notice failed, it is logged, the e-mail IS changed and the request is used up
        $I->assertSame([ILogger::EXCEPTION . ': The mail server is down.'], $logger->logged());
        $I->assertSame($new, $I->reload(UserEntity::class, $user->id)?->email);
        $I->assertSame(0, $I->em()->getRepository(UserEmailChangeRequestEntity::class)->count(['user' => $user->id]));
    }

    /**
     * The first mail (the confirmation) and the second (the warning): the request is already saved when the second one fails.
     *
     * @param Example<int, int> $example
     */
    #[DataProvider('mailsSentBeforeTheFailure')]
    public function aRequestWhoseMailCannotBeSentLeavesNothingWaiting(MutationTester $I, Example $example) : void
    {
        $sent = $example[0];
        assert(is_int($sent));
        $user = $I->createUser('echrequestfail');
        $service = $this->serviceWithoutMailServer($I, new CollectingLogger(), $sent);

        $I->expectThrowable(
            new RuntimeException('The mail server is down.'),
            static fn () => $service->request($user, 'new-' . $user->email)
        );

        $I->em()->clear();
        $I->assertSame(0, $I->em()->getRepository(UserEmailChangeRequestEntity::class)->count(['user' => $user->id]));
    }

    public function aNoticeOfAnAdministratorChangeThatCannotBeSentIsLogged(MutationTester $I) : void
    {
        $user = $I->createUser('echadminfail');
        $logger = new CollectingLogger();

        $this->serviceWithoutMailServer($I, $logger)
            ->tellAboutChangeByAdministrator($user, 'old-' . $user->email);

        $I->assertSame([ILogger::EXCEPTION . ': The mail server is down.'], $logger->logged());
    }

    /**
     * @return list<array{int}>
     */
    protected function mailsSentBeforeTheFailure() : array
    {
        return [[0], [1]];
    }

    /**
     * @param int $sent how many mails go out before the server is down
     */
    private function serviceWithoutMailServer(MutationTester $I, ILogger $logger, int $sent = 0) : UserEmailChangeService
    {
        $working = $I->grabService(IMailBuilderFactory::class);
        $asked = new ArrayObject();
        $builder = Stub::makeEmpty(
            IMailBuilderFactory::class,
            [
                'create' => static function () use ($working, $asked, $sent) : MailBuilder {
                    if ($asked->count() === $sent) {
                        throw new RuntimeException('The mail server is down.');
                    }

                    $asked->append(true);

                    return $working->create();
                },
            ],
        );

        return new UserEmailChangeService(
            $I->grabService(EntityManagerDecorator::class),
            $builder,
            $I->grabService(Translator::class),
            $I->grabService(MailTemplateDirectories::class),
            $I->grabService(LinkTokenService::class),
            $I->grabService(PendingRequestsService::class),
            $I->grabService(MailLogService::class),
            $I->grabService(RecordIdRule::class),
            $I->grabService(ClockInterface::class),
            $I->grabService(ExpiryRule::class),
            $I->grabService(EmailChangeRule::class),
            $logger,
        );
    }

    private function refusal(UserEmailChangeService $service, string $userId, string $token) : string
    {
        try {
            $service->confirm($userId, $token);
        } catch (EmailChangeException $exception) {
            return $exception->reason;
        }

        return 'confirmed';
    }
}
