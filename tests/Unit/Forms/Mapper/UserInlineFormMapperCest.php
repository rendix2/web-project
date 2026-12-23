<?php declare(strict_types=1);

namespace Tests\Unit\Forms\Mapper;

use App\Forms\Mapper\UserInlineFormMapper;
use App\Model\Entity\UserEntity;
use App\UI\Admin\User\List\UserInlineEditValues;
use DateTimeImmutable;
use Tests\Support\Unit\DefaultsContainer;
use Tests\Support\UnitTester;

/**
 * The inline edit of the admin user list <-> UserEntity. No database, no form: a recording container and plain entities.
 */
class UserInlineFormMapperCest
{
    public function aUserIsFilledWithNameSurnameAndTheActiveFlagAsNumber(UnitTester $I) : void
    {
        $user = new UserEntity(new DateTimeImmutable());
        $user->name = 'Eva';
        $user->surname = 'van der Berg';
        $user->username = 'eva';
        $user->password = 'secret-hash';
        $user->isActive = true;

        $container = new DefaultsContainer();
        new UserInlineFormMapper()->fill($container, $user);

        $I->assertSame(
            [
                'name' => 'Eva',
                'surname' => 'van der Berg',
                'username' => 'eva',
                'isActive' => 1,
            ],
            $container->defaults,
        );

        $user->isActive = false;
        new UserInlineFormMapper()->fill($container, $user);

        $I->assertSame(0, $container->defaults['isActive']);
    }

    public function everyFieldGoesToItsOwnProperty(UnitTester $I) : void
    {
        $edit = new UserInlineFormMapper()->edit($this->values('Jan Maria', 'van der Berg', 1));

        $I->assertSame('Jan Maria', $edit->name);
        $I->assertSame('van der Berg', $edit->surname);
        $I->assertSame('jan', $edit->username);
        $I->assertTrue($edit->isActive);
    }

    public function zeroIsNotActive(UnitTester $I) : void
    {
        $I->assertFalse(new UserInlineFormMapper()->edit($this->values('Jan', 'Novák', 0))->isActive);
    }

    private function values(string $name, string $surname, int $isActive) : UserInlineEditValues
    {
        $values = new UserInlineEditValues();
        $values->name = $name;
        $values->surname = $surname;
        $values->username = 'jan';
        $values->isActive = $isActive;

        return $values;
    }
}
