<?php declare(strict_types=1);

namespace Tests\E2E;

use App\Model\Entity\MailEntity;
use App\Model\Entity\UserEmailChangeRequestEntity;
use App\Model\Entity\UserEntity;
use Codeception\Util\Locator;
use Tests\Support\E2ETester;

/**
 * Way 3: the e-mail of an account changes in two steps: the link to confirm goes to the NEW address (nothing changes until it is opened), the
 * warning with the link "it was not me" to the CURRENT one. Opening that link only shows a page, the button cancels the request.
 */
class EmailChangeCest
{
    /** @var list<string> the addresses of the test (the log of the mails is cleaned by address) */
    private array $addresses;

    public function _before(E2ETester $I) : void
    {
        $this->addresses = [];
    }

    public function _after(E2ETester $I) : void
    {
        if ($this->addresses === []) {
            return;
        }

        $I->em()
            ->createQueryBuilder()
            ->delete(MailEntity::class, '_mail')
            ->where('_mail.emailTo IN (:addresses)')
            ->setParameter('addresses', $this->addresses)
            ->getQuery()
            ->execute();
    }

    public function theNewAddressConfirmsTheChange(E2ETester $I) : void
    {
        $user = $I->createUser('e2email');
        $old = $user->email;
        $new = 'changed' . random_int(100000, 999999) . '@example.com';
        $this->addresses = [$old, $new];

        $I->signInInBrowser($user->username, E2ETester::PASSWORD);
        $I->amOnPage('/web.user.change-email/');
        $I->fillField('currentPassword', E2ETester::PASSWORD);
        $I->fillField('email', $new);
        $I->click(Locator::find('button', ['name' => 'send']));
        $I->waitForMessage('Na novou adresu jsme poslali odkaz pro potvrzení.');

        // waiting: nothing changed, one request, the confirm link to the NEW address, the warning to the old one
        $waiting = $I->reload(UserEntity::class, $user->id);
        $I->assertNotNull($waiting);
        $I->assertSame($old, $waiting->email);
        $I->assertCount(1, $I->em()->getRepository(UserEmailChangeRequestEntity::class)->findBy(['user' => $user->id]));
        $I->assertSame(1, $I->countSentMails($new));
        $I->assertSame(1, $I->countSentMails($old));
        $confirm = $I->linkInSentMail($new, '/web.user.confirm-email/');
        $I->assertMatchesRegularExpression('~^/web\.user\.confirm-email/\?userId=' . $user->id . '&key=[0-9a-f]{64}$~', $confirm);
        $cancel = $I->linkInSentMail($old, '/web.user.cancel-email-change/');
        $I->assertMatchesRegularExpression('~^/web\.user\.cancel-email-change/\?userId=' . $user->id . '&key=[0-9a-f]{64}$~', $cancel);
        $I->assertNotSame($confirm, $cancel);

        // opening the link (a mail scanner does) changes nothing, the button does
        $I->amOnPage($confirm);
        $I->seeElement(Locator::find('form', ['id' => 'frm-confirmForm']));
        $opened = $I->reload(UserEntity::class, $user->id);
        $I->assertNotNull($opened);
        $I->assertSame($old, $opened->email);
        $I->assertCount(1, $I->em()->getRepository(UserEmailChangeRequestEntity::class)->findBy(['user' => $user->id]));

        $I->click(Locator::find('button', ['name' => 'confirm']));
        $I->waitForMessage('E-mail účtu byl změněn.');
        $changed = $I->reload(UserEntity::class, $user->id);
        $I->assertNotNull($changed);
        $I->assertSame($new, $changed->email);
        $I->assertSame([], $I->em()->getRepository(UserEmailChangeRequestEntity::class)->findBy(['user' => $user->id]));
    }

    public function theWarningLinkOnlyOpensPageAndTheButtonCancels(E2ETester $I) : void
    {
        $user = $I->createUser('e2ecancel');
        $current = $user->email;
        $new = 'changed' . random_int(100000, 999999) . '@example.com';
        $this->addresses = [$current, $new];

        $I->signInInBrowser($user->username, E2ETester::PASSWORD);
        $I->amOnPage('/web.user.change-email/');
        $I->fillField('currentPassword', E2ETester::PASSWORD);
        $I->fillField('email', $new);
        $I->click(Locator::find('button', ['name' => 'send']));
        $I->waitForMessage('Na novou adresu jsme poslali odkaz pro potvrzení.');
        $cancel = $I->linkInSentMail($current, '/web.user.cancel-email-change/');

        // opening the link (a mail scanner does) changes nothing
        $I->amOnPage($cancel);
        $I->seeElement(Locator::find('form', ['id' => 'frm-cancelForm']));
        $I->assertCount(1, $I->em()->getRepository(UserEmailChangeRequestEntity::class)->findBy(['user' => $user->id]));

        // the button cancels it: the request is gone, the address is the same, the confirm link of the new address is dead
        $confirm = $I->linkInSentMail($new, '/web.user.confirm-email/');
        $I->click(Locator::find('button', ['name' => 'cancel']));
        $I->waitForMessage('Žádost o změnu e-mailu byla zrušena.');
        $I->assertSame([], $I->em()->getRepository(UserEmailChangeRequestEntity::class)->findBy(['user' => $user->id]));
        $kept = $I->reload(UserEntity::class, $user->id);
        $I->assertNotNull($kept);
        $I->assertSame($current, $kept->email);

        $I->amOnPage($confirm);
        $I->click(Locator::find('button', ['name' => 'confirm']));
        $I->waitForMessage('Tento odkaz pro potvrzení e-mailu je neplatný nebo vypršel.');
        $unchanged = $I->reload(UserEntity::class, $user->id);
        $I->assertNotNull($unchanged);
        $I->assertSame($current, $unchanged->email);
    }
}
