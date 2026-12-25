<?php declare(strict_types=1);

namespace Tests\Mail;

use App\Model\Entity\MailEntity;
use App\Model\Entity\UserActivationEntity;
use App\Model\Entity\UserEmailChangeRequestEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordRequestEntity;
use App\Model\Enum\MailType;
use App\Model\Facade\ActivationFacade;
use App\Model\Facade\PasswordResetRequestFacade;
use App\Model\Facade\RegistrationFacade;
use App\Service\LinkTokenService;
use App\Service\PasswordChangedMailService;
use App\Service\UserEmailChangeService;
use App\UI\Web\User\Registration\RegistrationValues;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Codeception\Util\Locator;
use Contributte\Translation\Translator;
use DateTimeImmutable;
use Tests\Support\MailTester;

/**
 * Every mail of the application in every language (the kinds are the cases of `MailType` and the four templates of the change of the
 * e-mail): what a person gets, not how it was made. Each mail goes through the real service of the application and is read from the file
 * of the dev mailer.
 *
 * What is checked: the subject is the translation of its key in the language of the mail (not the key), the body has no key, no Latte
 * tag and no `%placeholder` left, the user's text is escaped, there is exactly ONE mail to the address and ONE line in the log of the
 * mails (to whom, type, subject; no body exists), the link has the secret of 64 hex characters and the database holds only its SHA-256
 * hash, and the link opens (what it promises happens).
 */
class EveryMailCest
{
    private const array LOCALES = ['cs', 'en', 'sk'];

    private const array KINDS = [
        'registration',
        'activationResend',
        'passwordReset',
        'passwordChanged',
        'emailConfirm',
        'emailRequested',
        'emailChanged',
        'emailChangedByAdmin',
    ];

    /**
     * The user text in a mail is escaped: a username with a tag in it (an entity can hold what a form refuses) is printed as text.
     */
    private const string TAG = 'x<i>tag';

    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('cases')]
    public function theMailIsComplete(MailTester $I, Example $example) : void
    {
        $kind = $example[0];
        $locale = $example[1];
        assert(is_string($kind) && is_string($locale));
        $translator = $I->grabService(Translator::class);
        $translator->setLocale($locale);

        $sent = $this->send($I, $kind);
        $mail = $I->sentMail($sent['to']);
        $subject = $I->mailSubject($mail);
        $body = $this->body($mail);

        // exactly one mail, one line of the log, no body kept
        $I->assertSame(1, $I->countSentMails($sent['to']), 'Exactly one mail to ' . $sent['to']);
        $log = $I->em()->getRepository(MailEntity::class)->findBy(['emailTo' => $sent['to']]);
        $I->assertCount(1, $log);
        $I->assertSame($sent['type'], $log[0]->type);
        $I->assertSame($subject, $log[0]->subject);

        // the language of the mail
        $expected = $translator->translate($sent['subjectKey']);
        $I->assertNotSame($sent['subjectKey'], $subject, 'The subject is a translation key.');
        $I->assertSame($expected, $subject);
        $I->assertNotSame('', $subject);

        // nothing untranslated, nothing unrendered; the links are not text
        $text = preg_replace('~https?:\S+~', '', $body);
        $I->assertDoesNotMatchRegularExpression('~\b[a-z]+(?:-[a-z]+)+\.[a-zA-Z.]+\b~', $text, 'A translation key stays in the mail.');
        $I->assertDoesNotMatchRegularExpression('~\{[$_/a-z]|%[a-zA-Z0-9_]+%|\{\{~', $text, 'A template tag or a placeholder stays in the mail.');
        $I->assertStringContainsString('<html', $body);

        // the text of the user is escaped
        $html = $this->htmlPart($body);
        $I->assertStringNotContainsString('<i>tag', $html, 'The text of the user is not escaped in the HTML part.');

        if ($sent['printsUsername']) {
            $I->assertStringContainsString('x&lt;i&gt;tag', $html);
            // the plain part is text: nothing there is an HTML tag, the name is printed as it is
            $I->assertStringContainsString('x<i>tag', $body);
        }

        if ($sent['path'] === null) {
            return;
        }

        $link = $I->linkInSentMail($sent['to'], $sent['path']);
        $secret = $I->mailSecret($mail);
        $I->assertMatchesRegularExpression('~^[0-9a-f]{64}$~', $secret);
        $I->assertStringContainsString($secret, $link);
        $I->assertStringContainsString((string) $sent['userId'], $link);
        $I->em()->clear();
        $I->assertTrue($sent['storesHashOf']($secret), 'The database does not hold the SHA-256 hash of the secret of the mail.');

        // the link opens: what it promises happens. A link that changes a state only shows a page with a button (a mail scanner opens every
        // link): opening it did nothing yet, the button does it
        $buttons = [
            '/web.user.activation/' => Locator::find('form', ['id' => 'frm-activateForm']),
            '/web.user.confirm-email/' => Locator::find('form', ['id' => 'frm-confirmForm']),
        ];
        $I->amOnPage($link);

        if (array_key_exists($sent['path'], $buttons)) {
            $I->assertFalse($sent['afterOpening'](), 'Opening the link of the mail alone already did what the button promises.');
            $password = $kind === 'registration' ? 'Secret-password-123!' : MailTester::PASSWORD;
            $I->submitForm($buttons[$sent['path']], $sent['path'] === '/web.user.activation/' ? ['password' => $password] : []);
        }

        $I->assertTrue($sent['afterOpening'](), 'Opening the link of the mail did not do what it promises.');
    }

    public function everyMailIsWrittenInEveryLanguage(MailTester $I) : void
    {
        $translator = $I->grabService(Translator::class);

        foreach (self::KINDS as $kind) {
            $subjects = [];
            $bodies = [];

            foreach (self::LOCALES as $locale) {
                $translator->setLocale($locale);
                $sent = $this->send($I, $kind);
                $mail = $I->sentMail($sent['to']);
                $subjects[$locale] = $I->mailSubject($mail);
                // the same text without what is made for the one mail (the addresses, the user, the secret): only the words stay
                $bodies[$locale] = (string) preg_replace(
                    ['~https?:\S+~', '~[0-9a-f]{64}~', '~mail\w+\d+~', '~x&lt;i&gt;tag\w*~', '~[\w.+-]+@example\.com~'],
                    '',
                    $this->body($mail),
                );
            }

            $I->assertNotSame($subjects['en'] ?? '', $subjects['cs'] ?? '', $kind . ': the English and the Czech subject are the same.');
            $I->assertNotSame($subjects['en'] ?? '', $subjects['sk'] ?? '', $kind . ': the English and the Slovak subject are the same.');
            $I->assertNotSame($bodies['en'] ?? '', $bodies['cs'] ?? '', $kind . ': the English and the Czech text are the same.');
            $I->assertNotSame($bodies['en'] ?? '', $bodies['sk'] ?? '', $kind . ': the English and the Slovak text are the same.');
            $I->assertNotSame($bodies['cs'] ?? '', $bodies['sk'] ?? '', $kind . ': the Czech and the Slovak text are the same.');
        }
    }

    /**
     * @return list<array{string, string}>
     */
    protected function cases() : array
    {
        $cases = [];

        foreach (self::KINDS as $kind) {
            foreach (self::LOCALES as $locale) {
                $cases[] = [$kind, $locale];
            }
        }

        return $cases;
    }

    /**
     * Makes the mail of a kind with the real service of the application, to an address of its own.
     *
     * @return array{to: string, type: MailType, subjectKey: string, path: ?string, userId: int, printsUsername: bool, storesHashOf: callable(string): bool, afterOpening: callable(): bool}
     */
    private function send(MailTester $I, string $kind) : array
    {
        $hash = fn (string $secret) : string => $I->grabService(LinkTokenService::class)->hash($secret);
        $always = static fn () : bool => true;

        if ($kind === 'registration') {
            $tag = 'mailreg' . random_int(100000, 999999);
            $values = new RegistrationValues();
            $values->name = 'Mail';
            $values->surname = 'Test';
            $values->username = $tag;
            $values->email = $tag . '@example.com';
            $values->password = 'Secret-password-123!';
            $values->homepage = '';
            $I->grabService(RegistrationFacade::class)->register($values);
            $user = $this->userOf($I, $values->email);

            return [
                'to' => $values->email,
                'type' => MailType::Registration,
                'subjectKey' => 'web-user-registration.mail.subject',
                'path' => '/web.user.activation/',
                'userId' => $user->id,
                'printsUsername' => false,
                'storesHashOf' => fn (string $secret) : bool => $this->activationHash($I, $user->id) === $hash($secret),
                'afterOpening' => fn () : bool => $this->userOf($I, $values->email)->isActive,
            ];
        }

        if ($kind === 'activationResend') {
            $user = $I->createUser('mailresend', false);
            $activation = new UserActivationEntity(new DateTimeImmutable());
            $activation->user = $user;
            $activation->activationKeyHash = str_repeat('0', 64);
            $user->addUserActivationEntity($activation);
            $I->em()->persist($activation);
            $I->em()->flush();
            $I->grabService(ActivationFacade::class)->resendActivation($user->email);
            $email = $user->email;

            return [
                'to' => $email,
                'type' => MailType::ActivationResend,
                'subjectKey' => 'web-user-registration.mail.subject',
                'path' => '/web.user.activation/',
                'userId' => $user->id,
                'printsUsername' => false,
                'storesHashOf' => fn (string $secret) : bool => $this->activationHash($I, $user->id) === $hash($secret),
                'afterOpening' => fn () : bool => $this->userOf($I, $email)->isActive,
            ];
        }

        if ($kind === 'passwordReset') {
            $user = $I->createUser('mailreset');
            $I->grabService(PasswordResetRequestFacade::class)->request($user->email, '203.0.113.' . random_int(1, 250));
            $email = $user->email;

            return [
                'to' => $email,
                'type' => MailType::PasswordReset,
                'subjectKey' => 'web-user-forgetPassword-request.subject',
                'path' => '/web.user.forget-password.change/',
                'userId' => $user->id,
                'printsUsername' => false,
                'storesHashOf' => function (string $secret) use ($I, $user, $hash) : bool {
                    $request = $I->em()->getRepository(UserPasswordRequestEntity::class)->findOneBy(['user' => $user->id]);

                    return $request !== null && $request->forgetKeyHash === $hash($secret);
                },
                'afterOpening' => $always,
            ];
        }

        $user = $I->createUser('mail' . strtolower($kind));
        $user->username .= self::TAG;
        $I->em()->flush();
        $email = $user->email;
        $userId = $user->id;

        if ($kind === 'passwordChanged') {
            $I->grabService(PasswordChangedMailService::class)->send($user);

            return [
                'to' => $email,
                'type' => MailType::PasswordChanged,
                'subjectKey' => 'web-user-changePassword.mail.changed.subject',
                'path' => null,
                'userId' => $userId,
                'printsUsername' => true,
                'storesHashOf' => $always,
                'afterOpening' => $always,
            ];
        }

        if ($kind === 'emailChangedByAdmin') {
            $I->grabService(UserEmailChangeService::class)->tellAboutChangeByAdministrator($user, 'old' . $email);

            return [
                'to' => 'old' . $email,
                'type' => MailType::EmailChanged,
                'subjectKey' => 'web-user-changeEmail.mail.changedByAdmin.subject',
                'path' => null,
                'userId' => $userId,
                'printsUsername' => true,
                'storesHashOf' => $always,
                'afterOpening' => $always,
            ];
        }

        $new = 'new' . $email;

        if ($kind === 'emailChanged') {
            // the request is written by hand (its mails would be two more to the old address), then the link is confirmed
            $token = $I->grabService(LinkTokenService::class)->generate();
            $request = new UserEmailChangeRequestEntity(new DateTimeImmutable());
            $request->user = $user;
            $request->newEmail = $new;
            $request->tokenHash = $hash($token);
            $request->cancelTokenHash = $hash($I->grabService(LinkTokenService::class)->generate());
            $I->em()->persist($request);
            $I->em()->flush();
            $I->grabService(UserEmailChangeService::class)->confirm((string) $userId, $token);

            return [
                'to' => $email,
                'type' => MailType::EmailChanged,
                'subjectKey' => 'web-user-changeEmail.mail.changed.subject',
                'path' => null,
                'userId' => $userId,
                'printsUsername' => true,
                'storesHashOf' => $always,
                'afterOpening' => $always,
            ];
        }

        $I->grabService(UserEmailChangeService::class)->request($user, $new);
        $confirm = $kind === 'emailConfirm';

        return [
            'to' => $confirm ? $new : $email,
            'type' => $confirm ? MailType::EmailChangeConfirm : MailType::EmailChangeRequested,
            'subjectKey' => $confirm ? 'web-user-changeEmail.mail.confirm.subject' : 'web-user-changeEmail.mail.requested.subject',
            'path' => $confirm ? '/web.user.confirm-email/' : '/web.user.cancel-email-change/',
            'userId' => $userId,
            'printsUsername' => true,
            'storesHashOf' => function (string $secret) use ($I, $userId, $hash, $confirm) : bool {
                $request = $I->em()->getRepository(UserEmailChangeRequestEntity::class)->findOneBy(['user' => $userId]);

                return $request !== null && ($confirm ? $request->tokenHash : $request->cancelTokenHash) === $hash($secret);
            },
            // the confirmation link changes the e-mail; the "it was not me" link only shows a page (opening changes nothing, mail scanners)
            'afterOpening' => function () use ($I, $userId, $new, $confirm) : bool {
                $I->em()->clear();
                $user = $I->em()->find(UserEntity::class, $userId);

                return $user !== null && ($confirm ? $user->email === $new : $user->email !== $new);
            },
        ];
    }

    private function userOf(MailTester $I, string $email) : UserEntity
    {
        $I->em()->clear();
        $user = $I->em()->getRepository(UserEntity::class)->findOneByEmail($email);
        $I->assertNotNull($user, 'There is no account of ' . $email);
        assert($user !== null);

        return $user;
    }

    private function activationHash(MailTester $I, int $userId) : string
    {
        $activation = $I->em()->getRepository(UserActivationEntity::class)->findOneBy(['user' => $userId]);

        return $activation === null ? '' : $activation->activationKeyHash;
    }

    /**
     * The HTML part of a multipart mail (the plain part follows the HTML tags of the user's text as they are).
     */
    private function htmlPart(string $body) : string
    {
        $position = strpos($body, 'Content-Type: text/html');

        return $position === false ? $body : substr($body, $position);
    }

    /**
     * The decoded body of the mail (the dev mailer writes it 8 bit, quoted-printable lines are joined).
     */
    private function body(string $mail) : string
    {
        $parts = explode("\r\n\r\n", $mail, 2);

        return quoted_printable_decode($parts[1] ?? '');
    }
}
