<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Rule\FullNameRule;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Tests\Support\UnitTester;

/**
 * FullNameRule: the quick edit has one text for "name surname"; it splits at the first run of white space and refuses anything else.
 */
class FullNameRuleCest
{
    /**
     * @param Example<int, string|null> $example
     */
    #[DataProvider('names')]
    public function aTextIsSplitOrRefused(UnitTester $I, Example $example) : void
    {
        $text = $example[0];
        assert(is_string($text));

        $parts = new FullNameRule()->split($text);

        if ($example[1] === null) {
            $I->assertNull($parts, 'Accepted: "' . $text . '"');

            return;
        }

        $I->assertSame(
            [
                'name' => $example[1],
                'surname' => $example[2],
            ],
            $parts,
            'Text: "' . $text . '"',
        );
    }

    public function aTextThatIsNotValidUtfEightIsRefused(UnitTester $I) : void
    {
        // built here, not in the data provider: the bytes of a data set are written to the report of the run as they are (not valid XML)
        $text = "\xff Jan Novák";

        $I->assertNull(new FullNameRule()->split($text));
        $I->assertNull(new FullNameRule()->split("Jan \xc3 Novák"));
    }

    /**
     * @param Example<int, string|null> $example
     */
    #[DataProvider('editedNames')]
    public function aStoredNameIsKeptUntilItsWordsChange(UnitTester $I, Example $example) : void
    {
        [$text, $name, $surname] = [$example[0], $example[1], $example[2]];
        assert(is_string($text) && is_string($name) && is_string($surname));

        $parts = new FullNameRule()->edited($text, $name, $surname);

        if ($example[3] === null) {
            $I->assertNull($parts, 'Accepted: "' . $text . '"');

            return;
        }

        $I->assertSame(
            [
                'name' => $example[3],
                'surname' => $example[4],
            ],
            $parts,
            'Text: "' . $text . '"',
        );
    }

    public function aTextThatIsNotValidUtfEightIsNoEdit(UnitTester $I) : void
    {
        $I->assertNull(new FullNameRule()->edited("\xff Jan Novák", 'Jan', 'Novák'));
    }

    /**
     * text, stored name, stored surname, expected name (`null` = refused), expected surname
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: string|null, 4?: string}>
     */
    protected function editedNames() : array
    {
        return [
            'two words of the name stay together' => ['Jan Maria Novák', 'Jan Maria', 'Novák', 'Jan Maria', 'Novák'],
            'two words of the surname' => ['Jan van Dyk', 'Jan', 'van Dyk', 'Jan', 'van Dyk'],
            'white space alone is no change' => ["  Jan\u{00A0} Maria\tNovák ", 'Jan Maria', 'Novák', 'Jan Maria', 'Novák'],
            'the stored white space stays too' => ['Jan Maria Novák', 'Jan  Maria', 'Novák', 'Jan  Maria', 'Novák'],
            'a stored empty surname' => ['Jan', 'Jan', '', 'Jan', ''],
            'an added accent is a change' => ['Jan Maria Novák', 'Jan Maria', 'Novak', 'Jan', 'Maria Novák'],
            'another case is a change' => ['jan Novák', 'Jan', 'Novák', 'jan', 'Novák'],
            'another word is a change, split at the first space' => ['Jan Maria Nováková', 'Jan Maria', 'Novák', 'Jan', 'Maria Nováková'],
            'one new word is refused' => ['Novák', 'Jan', 'Novák', null],
            'words joined together are a change' => ['JanMaria Novák', 'Jan Maria', 'Novák', 'JanMaria', 'Novák'],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: string|null, 2?: string}>
     */
    protected function names() : array
    {
        return [
            'two words' => ['Jan Novák', 'Jan', 'Novák'],
            'the surname keeps every other word' => ['Jan van der Berg', 'Jan', 'van der Berg'],
            'accents and capitals stay as typed' => ['ŠÁRKA Čápová', 'ŠÁRKA', 'Čápová'],
            'a run of spaces is one separator' => ['Jan    Novák', 'Jan', 'Novák'],
            'a tab or a no-break space separates too' => ["Jan\tNovák", 'Jan', 'Novák'],
            'a no-break space' => ["Jan\u{00A0}Novák", 'Jan', 'Novák'],
            'letters s and backslashes at the edges stay (Strings::trim() takes its argument as letters)' => ['sJan Lukás\\', 'sJan', 'Lukás\\'],
            'a single s at both edges' => ['s s', 's', 's'],
            'white space around is dropped' => ['  Jan Novák  ', 'Jan', 'Novák'],
            'no-break spaces around are dropped' => ["\u{00A0}Jan Novák\u{00A0}", 'Jan', 'Novák'],
            'an em space around and between' => ["\u{2003}Jan\u{2003}Novák\u{2003}", 'Jan', 'Novák'],
            'a leading no-break space and one word' => ["\u{00A0}Novák", null],
            'a trailing no-break space and one word' => ["Novák\u{00A0}", null],
            'only no-break spaces' => ["\u{00A0}\u{00A0}", null],
            'one word' => ['Novák', null],
            'one word with spaces around' => ['  Novák  ', null],
            'empty' => ['', null],
            'only spaces' => ['    ', null],
        ];
    }
}
