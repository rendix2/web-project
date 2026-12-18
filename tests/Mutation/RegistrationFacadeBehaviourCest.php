<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Model\Entity\UserActivationEntity;
use App\Model\Entity\UserEntity;
use App\Model\Facade\RegistrationFacade;
use App\UI\Web\User\Registration\RegistrationValues;
use Nette\Localization\Translator;
use Tests\Support\MutationTester;

/**
 * What RegistrationFacade promises: the registration mail goes to the person by name, with the link and the key of the activation.
 *
 * Target: app/Model/Facade/RegistrationFacade.php
 * Missed because: the registration mail was not asserted
 * Found: 2026-12-17 by `make infection` (the facade was split by action 2026-12-18)
 */
class RegistrationFacadeBehaviourCest
{
    public function theRegistrationMailGoesToThePersonWithTheActivationLink(MutationTester $I) : void
    {
        $tag = (string) random_int(100000, 999999);
        $values = new RegistrationValues();
        $values->name = 'Jana';
        $values->surname = 'Nováková';
        $values->username = 'infacreg' . $tag;
        $values->email = 'infacreg' . $tag . '@example.com';
        $values->password = 'Abcdefgh1234!x';

        $I->grabService(RegistrationFacade::class)->register($values);

        $user = $I->em()->getRepository(UserEntity::class)->findOneBy(['username' => $values->username]);
        $I->assertNotNull($user);
        $I->trackCreatedEntity(UserEntity::class, $user->id);
        $mail = $I->sentMail($values->email);
        $I->assertSame('Jana Nováková <' . $values->email . '>', $I->mailHeader($mail, 'To'), 'The mail has no name of the person (or in a wrong order).');
        $I->assertSame(
            $I->grabService(Translator::class)->translate('web-user-registration.mail.subject'),
            $I->mailSubject($mail),
            'The mail has another subject than its translation.'
        );
        $I->assertStringContainsString('userId=' . $user->id . '&amp;key=', $mail, 'The link has no id of the account.');
        $activation = $I->em()->getRepository(UserActivationEntity::class)->findOneBy(['user' => $user->id]);
        $I->assertNotNull($activation);
        $I->assertSame($activation->activationKeyHash, hash('sha256', $I->mailSecret($mail)), 'The link does not hold the activation key.');
    }
}
