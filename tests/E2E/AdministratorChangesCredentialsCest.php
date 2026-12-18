<?php declare(strict_types=1);

namespace Tests\E2E;

use App\Model\Entity\MailEntity;
use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordEntity;
use Codeception\Util\Locator;
use Nette\Security\Passwords;
use Tests\Support\E2ETester;

/**
 * Way 6: an administrator changes the e-mail and the password of another account on its page: the owner is told (the old address gets the
 * warning, the new password a notice), the history grows and the account signs in with the new password.
 */
class AdministratorChangesCredentialsCest
{
    private const string NEW_PASSWORD = 'Mnbvcxzl3456!k';

    public function theAdministratorChangesEmail(E2ETester $I) : void
    {
        $user = $I->createUser('e2eadmail');
        $other = $I->createUser('e2eadbystander');
        $old = $user->email;
        $new = 'by-admin' . random_int(100000, 999999) . '@example.com';
        $otherEmail = $other->email;
        $emailsBefore = count($I->em()->getRepository(UserEmailEntity::class)->findBy(['user' => $user->id]));

        $I->signInInBrowser('TestUsername', 'secret');
        $I->amOnPage('/admin.user.edit/default/' . $user->uuid->toString());
        $form = Locator::find('form', ['id' => 'frm-userEmail-form']);
        $I->fillField(Locator::find('input', ['id' => 'frm-userEmail-form-email']), $new);
        $I->click('Změnit e-mail', $form);
        $I->waitForMessage('E-mail byl změněn, na starou adresu odešlo upozornění.');

        $changed = $I->reload(UserEntity::class, $user->id);
        $I->assertNotNull($changed);
        $I->assertSame($new, $changed->email);
        $untouched = $I->reload(UserEntity::class, $other->id);
        $I->assertNotNull($untouched);
        $I->assertSame($otherEmail, $untouched->email);

        // the history keeps the old address, the OLD address is warned (once), a bystander is not told anything
        $I->assertCount($emailsBefore + 1, $I->em()->getRepository(UserEmailEntity::class)->findBy(['user' => $user->id]));
        $I->assertSame(1, $I->countSentMails($old));
        $I->assertSame(0, $I->countSentMails($otherEmail));

        $this->forgetMailsOf($I, [$old, $new]);
    }

    public function theAdministratorSetsNewPassword(E2ETester $I) : void
    {
        $user = $I->createUser('e2eadpw');
        $other = $I->createUser('e2eadpwother');
        $passwords = $I->grabService(Passwords::class);
        $otherHash = $other->password;
        $historyBefore = count($I->em()->getRepository(UserPasswordEntity::class)->findBy(['user' => $user->id]));

        $I->signInInBrowser('TestUsername', 'secret');
        $I->amOnPage('/admin.user.edit/default/' . $user->uuid->toString());
        $form = Locator::find('form', ['id' => 'frm-userPassword-form']);
        $I->fillField(Locator::find('input', ['id' => 'frm-userPassword-form-password']), self::NEW_PASSWORD);
        $I->fillField(Locator::find('input', ['id' => 'frm-userPassword-form-password2']), self::NEW_PASSWORD);
        $I->click('Nastavit heslo', $form);
        $I->waitForMessage('Heslo bylo změněno, uživatel dostal upozornění.');

        $changed = $I->reload(UserEntity::class, $user->id);
        $I->assertNotNull($changed);
        $I->assertTrue($passwords->verify(self::NEW_PASSWORD, $changed->password));
        $I->assertFalse($passwords->verify(E2ETester::PASSWORD, $changed->password));
        $untouched = $I->reload(UserEntity::class, $other->id);
        $I->assertNotNull($untouched);
        $I->assertSame($otherHash, $untouched->password);
        $I->assertCount($historyBefore + 1, $I->em()->getRepository(UserPasswordEntity::class)->findBy(['user' => $user->id]));

        // the owner got ONE notice, the bystander none
        $I->assertSame(1, $I->countSentMails($user->email));
        $I->assertSame('Heslo k účtu bylo změněno', $I->mailSubject($I->sentMail($user->email)));
        $I->assertSame(0, $I->countSentMails($other->email));

        // the owner signs in with the new password only
        $I->signOutInBrowser();
        $I->sendLoginForm($user->username, E2ETester::PASSWORD);
        $I->waitForMessage('Nesprávné uživatelské jméno nebo heslo.');
        $I->signInInBrowser($user->username, self::NEW_PASSWORD);
    }

    /**
     * @param list<string> $addresses
     */
    private function forgetMailsOf(E2ETester $I, array $addresses) : void
    {
        // the log of the mails is cleaned by the CURRENT address of a user: the old one of this test would stay
        $I->em()
            ->createQueryBuilder()
            ->delete(MailEntity::class, '_mail')
            ->where('_mail.emailTo IN (:addresses)')
            ->setParameter('addresses', $addresses)
            ->getQuery()
            ->execute();
    }
}
