<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Entity\MailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\MailType;
use App\Service\LastAdministratorService;
use Codeception\Util\Locator;
use DateTimeImmutable;
use Nette\Http\Session;
use Tests\Support\IntegrationTester;

class AccountDeletionCest
{
    public function theUserDeletesHisAccountWithHisPassword(IntegrationTester $I) : void
    {
        $user = $I->createUser('indelete', true, 'Normal');
        $id = $user->id;

        $mail = new MailEntity(new DateTimeImmutable());
        $mail->emailTo = $user->email;
        $mail->subject = 'subject';
        $mail->type = MailType::Registration;
        $I->em()->persist($mail);
        $I->em()->flush();

        $I->login($user->username, IntegrationTester::PASSWORD);

        $I->amOnPage('/web.user.delete-account/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-deleteForm']),
            [
                'currentPassword' => 'wrong password',
                'confirm' => '1',
            ],
        );
        $I->see('Heslo není správné.');
        $I->assertNotNull($I->reload(UserEntity::class, $id));

        $I->amOnPage('/web.user.delete-account/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-deleteForm']),
            [
                'currentPassword' => IntegrationTester::PASSWORD,
                'confirm' => '1',
            ],
        );
        $I->see('Váš účet byl smazán.');
        $stored = $I->grabService(Session::class)
            ->getSection('Nette.Http.UserStorage/')
            ->get('identity');
        $I->assertNull($stored, 'The identity of the deleted account stayed in the session.');

        $I->assertNull($I->reload(UserEntity::class, $id));
        $I->assertSame(0, $I->em()->getRepository(MailEntity::class)->count(['emailTo' => $mail->emailTo]));
        $I->seeLoginIsRequired('/web.user.edit/');
    }

    public function theLastAdministratorStays(IntegrationTester $I) : void
    {
        $admin = $I->em()->getRepository(UserEntity::class)->findOneByUsername('TestUsername');
        $I->assertNotNull($admin);

        // the question locks the administrators: it is asked in the transaction that writes the change (TransactionRequiredException otherwise)
        $I->em()
            ->wrapInTransaction(
                function () use ($I, $admin) : void {
                    $I->assertTrue($I->grabService(LastAdministratorService::class)->isLast($admin));

                    $second = $I->createUser('indeladmin', true, 'Admin');
                    $I->assertFalse($I->grabService(LastAdministratorService::class)->isLast($admin));
                    $I->assertFalse($I->grabService(LastAdministratorService::class)->isLast($second));

                    $I->assertFalse($I->grabService(LastAdministratorService::class)->isLast($I->createUser('indelplain', true, 'Normal')));
                }
            );
    }
}
