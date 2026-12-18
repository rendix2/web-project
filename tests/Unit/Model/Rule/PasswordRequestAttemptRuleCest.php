<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Rule\PasswordRequestAttemptRule;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use DateTimeImmutable;
use Tests\Support\UnitTester;

/**
 * PasswordRequestAttemptRule: 5 attempts within 900 seconds block, the window is counted back from the instant that comes in, and the email has one key.
 */
class PasswordRequestAttemptRuleCest
{
    public function theWindowIs900SecondsBack(UnitTester $I) : void
    {
        $now = new DateTimeImmutable('2030-06-15 12:00:00');

        $start = new PasswordRequestAttemptRule()->windowStart($now);

        $I->assertSame('2030-06-15 11:45:00', $start->format('Y-m-d H:i:s'));
        // the instant that came in is not changed (an immutable value)
        $I->assertSame('2030-06-15 12:00:00', $now->format('Y-m-d H:i:s'));
    }

    public function theWindowCrossesMidnightAndTheNewYear(UnitTester $I) : void
    {
        $start = new PasswordRequestAttemptRule()->windowStart(new DateTimeImmutable('2031-01-01 00:10:00'));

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

        $I->assertSame($example[1], new PasswordRequestAttemptRule()->isBlocked($count), 'attempts: ' . $count);
    }

    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('emails')]
    public function anAddressHasOneKeyWhateverItsCase(UnitTester $I, Example $example) : void
    {
        $typed = $example[0];
        assert(is_string($typed));

        $I->assertSame($example[1], new PasswordRequestAttemptRule()->emailKey($typed));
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
    protected function emails() : array
    {
        return [
            'lower case' => ['jan@example.com', 'jan@example.com'],
            'capitals' => ['Jan.Novak@Example.COM', 'jan.novak@example.com'],
            'diacritics' => ['ÁKOS@EXAMPLE.COM', 'ákos@example.com'],
            'empty' => ['', ''],
        ];
    }
}
