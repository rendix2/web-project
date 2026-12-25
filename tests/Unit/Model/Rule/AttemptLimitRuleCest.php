<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Enum\FormAttemptType;
use App\Model\Rule\AttemptLimitRule;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use DateTimeImmutable;
use Tests\Support\UnitTester;

/**
 * AttemptLimitRule: how far back the attempts count, at which count a form blocks, and the one writing of an e-mail.
 */
class AttemptLimitRuleCest
{
    public function theWindowStartsTheSecondsOfTheTypeBeforeNow(UnitTester $I) : void
    {
        $rule = new AttemptLimitRule();
        $now = new DateTimeImmutable('2030-06-15 12:00:00');

        $I->assertSame('2030-06-15 11:00:00', $rule->windowStart(FormAttemptType::Registration, $now)->format('Y-m-d H:i:s'));
        $I->assertSame('2030-06-15 11:45:00', $rule->windowStart(FormAttemptType::ActivationResend, $now)->format('Y-m-d H:i:s'));
        $I->assertSame('2030-06-15 11:45:00', $rule->windowStart(FormAttemptType::CurrentPassword, $now)->format('Y-m-d H:i:s'));
        $I->assertSame('2030-06-15 11:00:00', $rule->windowStart(FormAttemptType::EmailChange, $now)->format('Y-m-d H:i:s'));
        // the instant that came in is not changed (an immutable value)
        $I->assertSame('2030-06-15 12:00:00', $now->format('Y-m-d H:i:s'));
    }

    /**
     * @param Example<int, int|string> $example
     */
    #[DataProvider('counts')]
    public function theLastAllowedAttemptBlocksTheNext(UnitTester $I, Example $example) : void
    {
        $value = $example[0];
        $count = $example[1];
        assert(is_string($value) && is_int($count));
        $type = FormAttemptType::from($value);

        $I->assertSame($example[2], new AttemptLimitRule()->isBlocked($type, $count), $type->value . ' / ' . $count);
    }

    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('emails')]
    public function everyWritingOfAnAddressIsOneKey(UnitTester $I, Example $example) : void
    {
        $typed = $example[0];
        assert(is_string($typed));

        $I->assertSame($example[1], new AttemptLimitRule()->emailKey($typed));
    }

    /**
     * @return array<string, array{0: string, 1: int, 2: bool}>
     */
    protected function counts() : array
    {
        return [
            'e-mail change 4 of 5' => ['email_change', 4, false],
            'e-mail change 5 of 5' => ['email_change', 5, true],
            'registration none' => ['registration', 0, false],
            'registration 4 of 5' => ['registration', 4, false],
            'registration 5 of 5' => ['registration', 5, true],
            'registration 6' => ['registration', 6, true],
            'resend 2 of 3' => ['activation_resend', 2, false],
            'resend 3 of 3' => ['activation_resend', 3, true],
            'password 4 of 5' => ['current_password', 4, false],
            'password 5 of 5' => ['current_password', 5, true],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    protected function emails() : array
    {
        return [
            'already a key' => ['jan@example.com', 'jan@example.com'],
            'capitals' => ['Jan.Novak@Example.COM', 'jan.novak@example.com'],
            'spaces around' => ["  jan@example.com \t\n", 'jan@example.com'],
            'diacritics are lower cased too' => ['ÁKOS.ČECH@EXAMPLE.COM', 'ákos.čech@example.com'],
            'inner spaces stay (a validator refuses them elsewhere)' => ['a b@example.com', 'a b@example.com'],
            'empty' => ['', ''],
        ];
    }
}
