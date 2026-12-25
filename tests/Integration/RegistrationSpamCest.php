<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Entity\FormAttemptEntity;
use App\Model\Entity\UserEntity;
use Codeception\Attribute\Group;
use Codeception\Util\Locator;
use Contributte\Translation\Translator;
use Tests\Support\IntegrationTester;

/**
 * Registration against robots: the honeypot field and the limit per IP address.
 */
// serial (`make test-parallel`): the limit of registrations is per IP, every shard comes from the same one
#[Group('serial')]
class RegistrationSpamCest
{
    public function theHoneypotIsHiddenFromPeople(IntegrationTester $I) : void
    {
        $I->amOnPage('/web.user.registration/');

        $I->seeElement(Locator::firstElement('div.d-none input#frm-registrationForm-homepage'));
    }

    public function aFilledHoneypotCreatesNothingAndLooksLikeSuccess(IntegrationTester $I) : void
    {
        $tag = 'inbot' . random_int(100000, 999999);

        $this->register($I, $tag, 'http://spam.example.com');

        $I->see('byl vytvořen');
        $I->assertNull($I->em()->getRepository(UserEntity::class)->findOneByUsername($tag));

        $this->forgetAttempts($I, [$tag . '@example.com']);
    }

    public function theSixthRegistrationOfAnAddressWithinAnHourIsRefused(IntegrationTester $I) : void
    {
        $emails = [];

        for ($i = 1; $i <= 6; $i++) {
            $tag = 'inlimit' . $i . random_int(100000, 999999);
            $emails[] = $tag . '@example.com';
            $this->register($I, $tag, '');

            $user = $I->em()->getRepository(UserEntity::class)->findOneByUsername($tag);

            if ($i <= 5) {
                $I->assertNotNull($user, 'Registration ' . $i . ' was refused.');
                $I->trackCreatedEntity(UserEntity::class, $user->id);
            } else {
                $I->assertNull($user);
                $I->see('Příliš mnoho registrací');
            }
        }

        // a limited visitor does not learn which user names and addresses are taken
        $taken = $I->createUser('inlimittaken');
        $this->register($I, $taken->username, '');
        $I->dontSee($I->grabService(Translator::class)->translate('admin-user-edit.form.username.exists', ['username' => $taken->username]));
        $this->register($I, 'inlimitmail' . random_int(100000, 999999), '', $taken->email);
        $I->dontSee($I->grabService(Translator::class)->translate('admin-user-edit.form.email.exists', ['email' => $taken->email]));
        $emails[] = $taken->username . '@example.com';
        $emails[] = $taken->email;

        $this->forgetAttempts($I, $emails);
    }

    private function register(IntegrationTester $I, string $tag, string $homepage, ?string $email = null) : void
    {
        $I->amOnPage('/web.user.registration/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-registrationForm']),
            [
                'name' => 'Reg',
                'surname' => 'Spam',
                'username' => $tag,
                'email' => $email ?? $tag . '@example.com',
                'password' => IntegrationTester::PASSWORD,
                'password2' => IntegrationTester::PASSWORD,
                'homepage' => $homepage,
            ],
        );
        $I->seeResponseCodeIs(200);
        $I->em()->clear();
    }

    /**
     * @param list<string> $emails
     */
    private function forgetAttempts(IntegrationTester $I, array $emails) : void
    {
        $I->em()
            ->createQueryBuilder()
            ->delete(FormAttemptEntity::class, '_attempt')
            ->where('_attempt.email IN (:emails)')
            ->setParameter('emails', $emails)
            ->getQuery()
            ->execute();
    }
}
