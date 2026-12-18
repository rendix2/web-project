<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Rule\LoginAttemptRule;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use DateTimeImmutable;
use Tests\Support\UnitTester;

/**
 * LoginAttemptRule: 5 attempts within 900 seconds block, the window is counted back from the instant that comes in, and the username has one key.
 */
class LoginAttemptRuleCest
{
    public function theWindowIs900SecondsBack(UnitTester $I) : void
    {
        $now = new DateTimeImmutable('2030-06-15 12:00:00');

        $start = new LoginAttemptRule()->windowStart($now);

        $I->assertSame('2030-06-15 11:45:00', $start->format('Y-m-d H:i:s'));
        // the instant that came in is not changed (an immutable value)
        $I->assertSame('2030-06-15 12:00:00', $now->format('Y-m-d H:i:s'));
    }

    public function theWindowCrossesMidnightAndTheNewYear(UnitTester $I) : void
    {
        $start = new LoginAttemptRule()->windowStart(new DateTimeImmutable('2031-01-01 00:10:00'));

        $I->assertSame('2030-12-31 23:55:00', $start->format('Y-m-d H:i:s'));
    }

    /**
     * @param Example<int, int|bool> $example
     */
    #[DataProvider('counts')]
    public function theFifthAttemptBlocksTheSixth(UnitTester $I, Example $example) : void
    {
        $count = $example[0];
        assert(is_int($count));

        $I->assertSame($example[1], new LoginAttemptRule()->isBlocked($count), 'attempts: ' . $count);
    }

    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('usernames')]
    public function aUserNameHasOneKeyWhateverItsCase(UnitTester $I, Example $example) : void
    {
        $typed = $example[0];
        assert(is_string($typed));

        $I->assertSame($example[1], new LoginAttemptRule()->usernameKey($typed));
    }

    public function aLongerNameThanTheColumnIsCut(UnitTester $I) : void
    {
        $key = new LoginAttemptRule()->usernameKey(str_repeat('Ž', 600));

        $I->assertSame(512, mb_strlen($key));
        $I->assertSame(str_repeat('ž', 512), $key);
    }

    public function aNameOfExactlyTheLengthOfTheColumnIsKept(UnitTester $I) : void
    {
        $name = str_repeat('a', 512);

        $I->assertSame($name, new LoginAttemptRule()->usernameKey($name));
        $I->assertSame(str_repeat('a', 511), new LoginAttemptRule()->usernameKey(str_repeat('a', 511)));
    }

    /**
     * @return array<string, array{0: int, 1: bool}>
     */
    protected function counts() : array
    {
        return [
            'none' => [0, false],
            'one' => [1, false],
            'four' => [4, false],
            'five' => [5, true],
            'six' => [6, true],
            'a hundred' => [100, true],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    protected function usernames() : array
    {
        return [
            'lower case' => ['jan', 'jan'],
            'Admin and admin' => ['Admin', 'admin'],
            'all capitals' => ['ADMIN', 'admin'],
            'diacritics' => ['ŠÁRKA', 'šárka'],
            'spaces are kept (the form refuses them)' => [' Jan ', ' jan '],
            'empty' => ['', ''],
        ];
    }
}
