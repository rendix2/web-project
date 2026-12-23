<?php declare(strict_types=1);

namespace Tests\Unit\Forms\Mapper;

use App\Forms\Mapper\UserProfileFormMapper;
use App\Model\Entity\LanguageEntity;
use App\Model\Entity\UserEntity;
use App\UI\Web\User\Edit\EditUserProfileValues;
use DateTimeImmutable;
use Tests\Support\Unit\DefaultsContainer;
use Tests\Support\UnitTester;

/**
 * The form of the own profile <-> UserEntity. No database, no form: a recording container and a plain entity.
 */
class UserProfileFormMapperCest
{
    public function theNameAndTheSurnameAreFilled(UnitTester $I) : void
    {
        $user = new UserEntity(new DateTimeImmutable());
        $user->name = 'Jana';
        $user->surname = 'Nováková';
        $user->username = 'jana';
        $user->language = $this->language(7);

        $container = new DefaultsContainer();
        new UserProfileFormMapper()->fill($container, $user);

        $I->assertSame(
            [
                'name' => 'Jana',
                'surname' => 'Nováková',
                'language' => 7,
            ],
            $container->defaults,
            'Nothing else of the account is offered.',
        );
    }

    public function onlyTheNameTheSurnameAndTheLanguageAreWritten(UnitTester $I) : void
    {
        $user = new UserEntity(new DateTimeImmutable());
        $user->name = 'Old';
        $user->surname = 'Old';
        $user->username = 'kept';
        $user->isActive = true;
        $user->language = $this->language(1);

        $values = new EditUserProfileValues();
        $values->name = 'Nové';
        $values->surname = 'Jméno';
        $values->language = 2;
        $english = $this->language(2);

        $I->assertSame($user, new UserProfileFormMapper()->apply($values, $user, $english));
        $I->assertSame('Nové', $user->name);
        $I->assertSame('Jméno', $user->surname);
        $I->assertSame($english, $user->language);
        $I->assertSame('kept', $user->username);
        $I->assertTrue($user->isActive);
    }

    private function language(int $id) : LanguageEntity
    {
        $language = new LanguageEntity(new DateTimeImmutable());
        $language->id = $id;

        return $language;
    }
}
