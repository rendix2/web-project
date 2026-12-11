<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Model\Entity\FormAttemptEntity;
use App\Model\Entity\MailEntity;
use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserLoginAttemptEntity;
use App\Model\Entity\UserPasswordRequestAttemptEntity;
use App\Model\Enum\FormAttemptType;
use App\Model\Enum\MailType;
use App\Model\Facade\AccountDeletionFacade;
use DateTimeImmutable;
use Tests\Support\MutationTester;

/**
 * Deleting an account removes every record that names it only by e-mail or username (AccountDeletionFacade): mails, form attempts,
 * password request attempts, login attempts - for the current and the old addresses, in any case and also with accents - and none
 * of somebody else.
 *
 * Target: app/Model/Facade/AccountDeletionFacade.php
 * Missed because: only the mails of the plain ASCII address were asserted; the deletion of form attempts and password requests, and the lower-casing of accented capitals, were not
 * Found: 2026-12-17 by `make infection`
 */
class AccountDeletionFacadeCest
{
    public function everyRecordThatNamesTheAccountIsDeletedAndNoneOfSomebodyElse(MutationTester $I) : void
    {
        $user = $I->createUser('indelfacade');
        $tag = (string) random_int(100000, 999999);
        // stored by hand with capitals and accents: the database lower-cases them, so must the list we send it
        $user->email = 'Ěščř' . $tag . '@Example.com';
        $user->username = 'ÁdaMazaný' . $tag;
        $old = new UserEmailEntity(new DateTimeImmutable());
        $old->user = $user;
        $old->email = 'ŠÁRKA' . $tag . '@Example.com';
        $user->emails->add($old);
        $I->em()->persist($old);
        $I->em()->flush();
        $foreignEmail = 'someone' . $tag . '@example.com';

        $addressByKey = [$user->email, $old->email, mb_strtoupper($old->email), $foreignEmail];

        foreach ($addressByKey as $address) {
            $this->recordsFor($I, $address);
        }

        $login = new UserLoginAttemptEntity(new DateTimeImmutable());
        $login->username = mb_strtoupper($user->username);
        $login->ipAddress = '203.0.113.20';
        $I->em()->persist($login);
        $foreignLogin = new UserLoginAttemptEntity(new DateTimeImmutable());
        $foreignLogin->username = 'someoneelse' . $tag;
        $foreignLogin->ipAddress = '203.0.113.21';
        $I->em()->persist($foreignLogin);
        $I->em()->flush();
        $id = $user->id;
        $emails = [mb_strtolower($user->email), mb_strtolower($old->email)];

        $I->grabService(AccountDeletionFacade::class)->delete($user);

        $I->assertNull($I->reload(UserEntity::class, $id));
        foreach ($emails as $address) {
            $I->assertSame(
                0,
                $this->count($I, MailEntity::class, static fn (MailEntity $row) : string => $row->emailTo, $address),
                'Sent mails of ' . $address . ' stay.'
            );
            $I->assertSame(
                0,
                $this->count($I, FormAttemptEntity::class, static fn (FormAttemptEntity $row) : string => $row->email, $address),
                'Form attempts of ' . $address . ' stay.'
            );
            $I->assertSame(
                0,
                $this->count($I, UserPasswordRequestAttemptEntity::class, static fn (UserPasswordRequestAttemptEntity $row) : string => $row->email, $address),
                'Password requests of ' . $address . ' stay.'
            );
        }

        $I->assertSame(
            0,
            $this->count($I, UserLoginAttemptEntity::class, static fn (UserLoginAttemptEntity $row) : string => $row->username, mb_strtoupper($user->username)),
            'Failed logins of the username stay.'
        );
        $I->assertSame(
            1,
            $this->count($I, UserLoginAttemptEntity::class, static fn (UserLoginAttemptEntity $row) : string => $row->username, $foreignLogin->username),
            'A failed login of somebody else was deleted.'
        );
        $I->assertSame(1, $this->count($I, MailEntity::class, static fn (MailEntity $row) : string => $row->emailTo, $foreignEmail));
        $I->assertSame(1, $this->count($I, FormAttemptEntity::class, static fn (FormAttemptEntity $row) : string => $row->email, $foreignEmail));
        $I->assertSame(
            1,
            $this->count($I, UserPasswordRequestAttemptEntity::class, static fn (UserPasswordRequestAttemptEntity $row) : string => $row->email, $foreignEmail)
        );
    }

    private function recordsFor(MutationTester $I, string $address) : void
    {
        $mail = new MailEntity(new DateTimeImmutable());
        $mail->emailTo = $address;
        $mail->subject = 'subject';
        $mail->type = MailType::Registration;
        $I->em()->persist($mail);

        $attempt = new FormAttemptEntity(new DateTimeImmutable());
        $attempt->type = FormAttemptType::ActivationResend;
        $attempt->email = $address;
        $attempt->ipAddress = '203.0.113.30';
        $I->em()->persist($attempt);

        $request = new UserPasswordRequestAttemptEntity(new DateTimeImmutable());
        $request->email = $address;
        $request->ipAddress = '203.0.113.31';
        $I->em()->persist($request);
        $I->em()->flush();
    }

    /**
     * Rows whose field is the value in any case (compared in PHP: no dynamic query).
     *
     * @template T of object
     * @param class-string<T> $entity
     * @param callable(T): string $field
     */
    private function count(MutationTester $I, string $entity, callable $field, string $value) : int
    {
        $I->em()->clear();
        $count = 0;

        foreach ($I->em()->getRepository($entity)->findAll() as $row) {
            if (mb_strtolower($field($row)) === mb_strtolower($value)) {
                $count++;
            }
        }

        return $count;
    }
}
