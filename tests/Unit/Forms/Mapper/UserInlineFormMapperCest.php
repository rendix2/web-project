<?php declare(strict_types=1);

namespace Tests\Unit\Forms\Mapper;

use App\Forms\Mapper\UserInlineFormMapper;
use App\Model\Entity\UserEntity;
use App\Model\Rule\FullNameRule;
use App\UI\Admin\User\List\UserInlineEditValues;
use DateTimeImmutable;
use Tests\Support\Unit\DefaultsContainer;
use Tests\Support\UnitTester;

/**
 * The inline edit of the admin user list <-> UserEntity. No database, no form: a recording container and plain entities.
 */
class UserInlineFormMapperCest
{
    public function aUserIsFilledWithOneFullNameAndTheActiveFlagAsNumber(UnitTester $I) : void
    {
        $user = new UserEntity(new DateTimeImmutable());
        $user->name = 'Eva';
        $user->surname = 'van der Berg';
        $user->username = 'eva';
        $user->password = 'secret-hash';
        $user->isActive = true;

        $container = new DefaultsContainer();
        new UserInlineFormMapper(new FullNameRule())->fill($container, $user);

        $I->assertSame(
            [
                'fullName' => 'Eva van der Berg',
                'username' => 'eva',
                'isActive' => 1,
            ],
            $container->defaults,
        );

        $user->isActive = false;
        new UserInlineFormMapper(new FullNameRule())->fill($container, $user);

        $I->assertSame(0, $container->defaults['isActive']);
    }

    public function theFullNameIsSplitAtTheFirstWhiteSpace(UnitTester $I) : void
    {
        $values = new UserInlineEditValues();
        $values->fullName = "  Jan\u{00A0} van der Berg ";
        $values->username = 'jan';
        $values->isActive = 1;

        $edit = new UserInlineFormMapper(new FullNameRule())->edit($values);

        $I->assertNotNull($edit);
        $I->assertSame('Jan', $edit->name);
        $I->assertSame('van der Berg', $edit->surname);
        $I->assertSame('jan', $edit->username);
        $I->assertTrue($edit->isActive);
    }

    public function oneWordIsNoFullName(UnitTester $I) : void
    {
        $values = new UserInlineEditValues();
        $values->fullName = 'Jan';
        $values->username = 'jan';
        $values->isActive = 1;

        $I->assertNull(new UserInlineFormMapper(new FullNameRule())->edit($values));
    }

    public function zeroIsNotActive(UnitTester $I) : void
    {
        $values = new UserInlineEditValues();
        $values->fullName = 'Jan Novák';
        $values->username = 'jan';
        $values->isActive = 0;

        $edit = new UserInlineFormMapper(new FullNameRule())->edit($values);

        $I->assertNotNull($edit);
        $I->assertFalse($edit->isActive);
    }
}
