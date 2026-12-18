<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Rule\PasswordHashRule;
use Nette\Security\Passwords;
use Tests\Support\UnitTester;

/**
 * PasswordHashRule over real hashes (bcrypt with a small cost, so it is fast): a text matches the hash of its own password only, the history
 * is searched whole, and a hash made with other settings than today's is made again.
 */
class PasswordHashRuleCest
{
    private const string PASSWORD = 'Abcdefgh1234!x';

    public function aPasswordMatchesItsOwnHashOnly(UnitTester $I) : void
    {
        $rule = $this->rule(5);
        $hash = $this->hash(self::PASSWORD, 5);

        $I->assertTrue($rule->matches(self::PASSWORD, $hash));
        $I->assertFalse($rule->matches('Abcdefgh1234!y', $hash));
        $I->assertFalse($rule->matches('', $hash));
        $I->assertFalse($rule->matches(self::PASSWORD, $this->hash('another password', 5)));
    }

    public function theHistoryIsSearchedWholeNotOnlyItsFirstOrLastHash(UnitTester $I) : void
    {
        $rule = $this->rule(5);
        $history = [$this->hash('first-Password1!', 4), $this->hash(self::PASSWORD, 4), $this->hash('last-Password1!', 4)];

        $I->assertTrue($rule->matchesAny('first-Password1!', $history));
        $I->assertTrue($rule->matchesAny(self::PASSWORD, $history));
        $I->assertTrue($rule->matchesAny('last-Password1!', $history));
        $I->assertFalse($rule->matchesAny('never-Used1234!', $history));
        $I->assertFalse($rule->matchesAny(self::PASSWORD, []));
    }

    public function eachIterableWorksAsHistory(UnitTester $I) : void
    {
        $generator = (static function () : \Generator {
            yield 'not a hash of this password';
        })();

        $I->assertFalse($this->rule(5)->matchesAny(self::PASSWORD, $generator));
        $I->assertTrue($this->rule(5)->matchesAny(self::PASSWORD, new \ArrayIterator([$this->hash(self::PASSWORD, 4)])));
    }

    public function aHashWithTodaysSettingsIsLeftAlone(UnitTester $I) : void
    {
        $I->assertNull($this->rule(5)->rehashed(self::PASSWORD, $this->hash(self::PASSWORD, 5)));
    }

    public function anOutdatedHashIsMadeAgainWithTodaysSettings(UnitTester $I) : void
    {
        $rule = $this->rule(5);
        $old = $this->hash(self::PASSWORD, 4);

        $new = $rule->rehashed(self::PASSWORD, $old);

        $I->assertNotNull($new);
        $I->assertNotSame($old, $new);
        $I->assertTrue($rule->matches(self::PASSWORD, $new));
        $I->assertNull($rule->rehashed(self::PASSWORD, $new), 'The new hash is still outdated.');
        $I->assertSame(5, password_get_info($new)['options']['cost']);
    }

    private function rule(int $cost) : PasswordHashRule
    {
        return new PasswordHashRule(new Passwords(PASSWORD_BCRYPT, ['cost' => $cost]));
    }

    private function hash(string $plain, int $cost) : string
    {
        return new Passwords(PASSWORD_BCRYPT, ['cost' => $cost])->hash($plain);
    }
}
