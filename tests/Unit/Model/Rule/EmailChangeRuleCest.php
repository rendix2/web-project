<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Enum\EmailChangeVerdict;
use App\Model\Rule\EmailChangeRule;
use ArrayObject;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Tests\Support\UnitTester;

/**
 * EmailChangeRule: the writing of an address, the "same address" test, the shape of the secret of a link and what a confirmation link
 * comes to - with the expensive question (is the address taken) asked only when it matters.
 */
class EmailChangeRuleCest
{
    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('addresses')]
    public function anAddressIsKeptTrimmedAndLowerCase(UnitTester $I, Example $example) : void
    {
        $typed = $example[0];
        assert(is_string($typed));

        $I->assertSame($example[1], new EmailChangeRule()->normalize($typed));
    }

    /**
     * @param Example<int, string|bool> $example
     */
    #[DataProvider('pairs')]
    public function theSameAddressIsRecognizedWhateverTheCase(UnitTester $I, Example $example) : void
    {
        $first = $example[0];
        $second = $example[1];
        assert(is_string($first) && is_string($second));

        $rule = new EmailChangeRule();

        $I->assertSame($example[2], $rule->isSameAddress($first, $second), $first . ' / ' . $second);
        $I->assertSame($example[2], $rule->isSameAddress($second, $first), $second . ' / ' . $first);
    }

    /**
     * @param Example<int, string|bool> $example
     */
    #[DataProvider('tokens')]
    public function tokenShapeIsStrict(UnitTester $I, Example $example) : void
    {
        $token = $example[0];
        assert(is_string($token));

        $I->assertSame($example[1], new EmailChangeRule()->tokenHasTheRightShape($token), '"' . $token . '"');
    }

    public function anUnknownLinkIsUnknownAndNothingIsAskedAboutTheAddress(UnitTester $I) : void
    {
        $asked = new ArrayObject();

        $verdict = new EmailChangeRule()->verdict(
            false,
            false,
            static function () use ($asked) : bool {
                $asked->append(1);

                return false;
            },
        );

        $I->assertSame(EmailChangeVerdict::Unknown, $verdict);
        $I->assertCount(0, $asked);
    }

    public function anExpiredLinkIsExpiredAndNothingIsAskedAboutTheAddress(UnitTester $I) : void
    {
        $asked = new ArrayObject();

        $verdict = new EmailChangeRule()->verdict(
            true,
            true,
            static function () use ($asked) : bool {
                $asked->append(1);

                return true;
            },
        );

        $I->assertSame(EmailChangeVerdict::Expired, $verdict);
        $I->assertCount(0, $asked);
    }

    public function aLinkForAnAddressOfAnotherAccountIsTaken(UnitTester $I) : void
    {
        $I->assertSame(EmailChangeVerdict::Taken, new EmailChangeRule()->verdict(true, false, static fn () : bool => true));
    }

    public function knownFreshLinkForFreeAddressConfirms(UnitTester $I) : void
    {
        $I->assertSame(EmailChangeVerdict::Confirmed, new EmailChangeRule()->verdict(true, false, static fn () : bool => false));
    }

    public function anUnknownAndAnExpiredLinkAreToldTheSameWay(UnitTester $I) : void
    {
        $I->assertSame('invalid', EmailChangeVerdict::Unknown->reason());
        $I->assertSame('invalid', EmailChangeVerdict::Expired->reason());
        $I->assertSame('taken', EmailChangeVerdict::Taken->reason());
        $I->assertNull(EmailChangeVerdict::Confirmed->reason());
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    protected function addresses() : array
    {
        return [
            'already normal' => ['jan@example.com', 'jan@example.com'],
            'capitals' => ['Jan.Novak@Example.COM', 'jan.novak@example.com'],
            'spaces and a tab around' => ["  jan@example.com \t", 'jan@example.com'],
            'diacritics' => ['ÁKOS@EXAMPLE.COM', 'ákos@example.com'],
            'empty' => ['', ''],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: bool}>
     */
    protected function pairs() : array
    {
        return [
            'equal' => ['a@example.com', 'a@example.com', true],
            'other case' => ['A@Example.com', 'a@example.com', true],
            'accented capitals' => ['ĚŠČŘ@Example.com', 'ěščř@example.com', true],
            'another local part' => ['a@example.com', 'b@example.com', false],
            'another domain' => ['a@example.com', 'a@example.org', false],
            'a space is a difference' => [' a@example.com', 'a@example.com', false],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    protected function tokens() : array
    {
        return [
            'sixty four hex' => [str_repeat('a1', 32), true],
            'all digits' => [str_repeat('7', 64), true],
            'sixty three' => [str_repeat('a', 63), false],
            'sixty five' => [str_repeat('a', 65), false],
            'upper case hex' => [str_repeat('A', 64), false],
            'a non hex character' => [str_repeat('a', 63) . 'g', false],
            'a newline at the end' => [str_repeat('a', 64) . "\n", false],
            'empty' => ['', false],
            'a sql quote' => [str_repeat('a', 63) . "'", false],
        ];
    }
}
