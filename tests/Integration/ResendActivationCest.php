<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Entity\MailEntity;
use App\Model\Entity\UserActivationEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\MailType;
use App\Model\Facade\AdminUserUpdateFacade;
use App\UI\Admin\User\Edit\EditUserValues;
use Codeception\Util\Locator;
use DateTimeImmutable;
use Tests\Support\IntegrationTester;

/**
 * Web:User:ResendActivation - a new link for a registration that waits for its activation, and for nobody else.
 */
class ResendActivationCest
{
    private const string SENT = 'poslali jsme na ni nový odkaz';

    public function theWaitingAccountGetsNewWorkingLink(IntegrationTester $I) : void
    {
        $user = $this->waitingUser($I, new DateTimeImmutable('-1 hour'));

        $this->request($I, strtoupper($user->email));
        $I->see(self::SENT);

        $activation = $this->activation($I, $user->id);
        $I->assertNotNull($activation);
        $I->assertNotSame(hash('sha256', 'oldkey' . $user->id), $activation->activationKeyHash);
        $I->assertGreaterThan(new DateTimeImmutable('+23 hours'), $activation->validUntil);

        $mails = $I->em()->getRepository(MailEntity::class)->findBy(['emailTo' => $user->email]);
        $I->assertCount(1, $mails);
        $I->assertSame(MailType::ActivationResend, $mails[0]->type);
        $key = $I->keyFromSentMail($user->email, 'key');
        $I->assertSame(hash('sha256', $key), $activation->activationKeyHash);

        $I->pressLinkButton(
            '/web.user.activation/?userId=' . $user->id . '&key=' . $key,
            Locator::find('form', ['id' => 'frm-activateForm']),
            ['password' => IntegrationTester::PASSWORD],
        );
        $activated = $I->reload(UserEntity::class, $user->id);
        $I->assertNotNull($activated);
        $I->assertTrue($activated->isActive);
    }

    public function nothingIsSentToAnActiveAccountAndTheAnswerIsTheSame(IntegrationTester $I) : void
    {
        $user = $I->createUser('inresendactive');

        $this->request($I, $user->email);
        $I->see(self::SENT);
        $this->request($I, 'nobody' . random_int(100000, 999999) . '@example.com');
        $I->see(self::SENT);

        $I->assertSame(0, $I->em()->getRepository(MailEntity::class)->count(['emailTo' => $user->email]));
    }

    public function anActiveAccountWithWaitingActivationKeepsItAsItWas(IntegrationTester $I) : void
    {
        $user = $this->waitingUser($I, new DateTimeImmutable('+1 hour'));
        $user->isActive = true;
        $I->em()->flush();

        $this->request($I, $user->email);
        $I->see(self::SENT);

        $activation = $this->activation($I, $user->id);
        $I->assertNotNull($activation);
        $I->assertSame(hash('sha256', 'oldkey' . $user->id), $activation->activationKeyHash);
        $I->assertLessThan(new DateTimeImmutable('+2 hours'), $activation->validUntil);
        $I->assertSame(0, $I->em()->getRepository(MailEntity::class)->count(['emailTo' => $user->email]));
    }

    public function theAccountWithoutWaitingActivationStaysDeactivated(IntegrationTester $I) : void
    {
        $user = $I->createUser('inresendoff', false);

        $this->request($I, $user->email);

        $I->assertNull($this->activation($I, $user->id));
        $I->assertSame(0, $I->em()->getRepository(MailEntity::class)->count(['emailTo' => $user->email]));
    }

    public function anAccountTheAdminActivatedAndDeactivatedCannotActivateItself(IntegrationTester $I) : void
    {
        $user = $this->waitingUser($I, new DateTimeImmutable('+1 day'));
        $facade = $I->grabService(AdminUserUpdateFacade::class);

        $isActives = [true, false];

        foreach ($isActives as $isActive) {
            $values = new EditUserValues();
            $values->name = $user->name;
            $values->surname = $user->surname;
            $values->username = $user->username;
            $values->isActive = $isActive;
            $facade->update($user->uuid->toString(), $values);
        }

        $I->assertNull($this->activation($I, $user->id));
    }

    public function theNumberOfRequestsIsLimited(IntegrationTester $I) : void
    {
        $user = $this->waitingUser($I, new DateTimeImmutable('+1 day'));

        for ($i = 0; $i < 5; $i++) {
            $this->request($I, $user->email);
            $I->see(self::SENT);
        }

        $I->assertSame(3, $I->em()->getRepository(MailEntity::class)->count(['emailTo' => $user->email]));
    }

    private function waitingUser(IntegrationTester $I, DateTimeImmutable $validUntil) : UserEntity
    {
        $user = $I->createUser('inresend', false);

        $activation = new UserActivationEntity(new DateTimeImmutable());
        $activation->user = $user;
        $activation->activationKeyHash = hash('sha256', 'oldkey' . $user->id);
        $activation->validUntil = $validUntil;
        $user->addUserActivationEntity($activation);

        $I->em()->persist($activation);
        $I->em()->flush();

        return $user;
    }

    private function request(IntegrationTester $I, string $email) : void
    {
        $I->amOnPage('/web.user.resend-activation/');
        $I->submitForm(Locator::find('form', ['id' => 'frm-resendForm']), ['email' => $email]);
        $I->seeResponseCodeIs(200);
    }

    private function activation(IntegrationTester $I, int $userId) : ?UserActivationEntity
    {
        $I->em()->clear();

        return $I->em()->getRepository(UserActivationEntity::class)->findOneBy(['user' => $userId]);
    }
}
