<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Entity\LanguageEntity;
use App\Model\Entity\UserEntity;
use App\Model\Facade\UserProfileUpdateFacade;
use App\UI\Web\User\Edit\EditUserProfileValues;
use Tests\Support\IntegrationTester;

/**
 * UserProfileUpdateFacade: the name and the surname of the own account, nothing else.
 */
class UserProfileUpdateFacadeCest
{
    public function onlyTheNameAndTheSurnameChangeAndTheChangeIsRemembered(IntegrationTester $I) : void
    {
        $user = $I->createUser('profilefacade');
        $id = $user->id;
        $username = $user->username;
        $email = $user->email;
        $hash = $user->password;
        $values = new EditUserProfileValues();
        $values->name = 'Nová';
        $values->surname = 'Příjmení';
        $english = $I->em()->getRepository(LanguageEntity::class)->findOneBy(['locale' => 'en']);
        $I->assertNotNull($english);
        $values->language = $english->id;

        $I->grabService(UserProfileUpdateFacade::class)->update($id, $values);

        $saved = $I->reload(UserEntity::class, $id);
        $I->assertNotNull($saved);
        $I->assertSame('Nová', $saved->name);
        $I->assertSame('Příjmení', $saved->surname);
        $I->assertSame('en', $saved->language->locale);
        $I->assertNotNull($saved->updatedAt);
        $I->assertSame($username, $saved->username);
        $I->assertSame($email, $saved->email);
        $I->assertSame($hash, $saved->password);
        $I->assertTrue($saved->isActive);
    }

    public function theIdMayBeTextAsTheIdentityKeepsIt(IntegrationTester $I) : void
    {
        $user = $I->createUser('profilefacadetext');
        $id = $user->id;
        $values = new EditUserProfileValues();
        $values->name = 'Textová';
        $values->surname = $user->surname;
        $values->language = $user->language->id;

        $I->grabService(UserProfileUpdateFacade::class)->update((string) $id, $values);

        $I->assertSame('Textová', $I->reload(UserEntity::class, $id)?->name);
    }

    public function anUnknownAccountIsAnError(IntegrationTester $I) : void
    {
        $values = new EditUserProfileValues();
        $values->name = 'Nobody';
        $values->surname = 'Nobody';
        $values->language = 1;
        $facade = $I->grabService(UserProfileUpdateFacade::class);

        $I->expectThrowable(\Throwable::class, static fn () => $facade->update(999999999999, $values));
    }
}
