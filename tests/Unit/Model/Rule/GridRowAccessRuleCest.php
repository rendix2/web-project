<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Enum\GridRowVerdict;
use App\Model\Rule\GridRowAccessRule;
use ArrayObject;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use stdClass;
use Tests\Support\UnitTester;

/**
 * GridRowAccessRule: every branch, what is asked in it and in which order.
 */
class GridRowAccessRuleCest
{
    public function aMalformedIdIsNotFoundAndNothingIsAsked(UnitTester $I) : void
    {
        $asked = new ArrayObject();

        $verdict = $this->verdict($asked, false, true, new stdClass(), true);

        $I->assertSame(GridRowVerdict::NotFound, $verdict);
        $I->assertSame([], $asked->getArrayCopy());
    }

    public function aRowTheGridDoesNotShowIsNotFoundAndNotLoaded(UnitTester $I) : void
    {
        $asked = new ArrayObject();

        $verdict = $this->verdict($asked, true, false, new stdClass(), true);

        $I->assertSame(GridRowVerdict::NotFound, $verdict);
        $I->assertSame(['visible'], $asked->getArrayCopy());
    }

    public function withNoConditionTheRowIsNotLoaded(UnitTester $I) : void
    {
        $asked = new ArrayObject();

        $verdict = new GridRowAccessRule()->verdict(
            true,
            function () use ($asked) : bool {
                $asked->append('visible');

                return true;
            },
            null,
            function () use ($asked) : ?object {
                $asked->append('find');

                return null;
            },
        );

        $I->assertSame(GridRowVerdict::Allowed, $verdict);
        $I->assertSame(['visible'], $asked->getArrayCopy());
    }

    public function aRowThatCannotBeLoadedIsNotFoundAndTheConditionIsNotAsked(UnitTester $I) : void
    {
        $asked = new ArrayObject();

        $verdict = $this->verdict($asked, true, true, null, true);

        $I->assertSame(GridRowVerdict::NotFound, $verdict);
        $I->assertSame(['visible', 'find'], $asked->getArrayCopy());
    }

    /**
     * @param Example<int, mixed> $example
     */
    #[DataProvider('answers')]
    public function onlyExactlyTrueAllows(UnitTester $I, Example $example) : void
    {
        $asked = new ArrayObject();

        $verdict = $this->verdict($asked, true, true, new stdClass(), $example[0]);

        $I->assertSame($example[1], $verdict);
        $I->assertSame(['visible', 'find', 'condition'], $asked->getArrayCopy());
    }

    /**
     * @return array<string, array{0: mixed, 1: GridRowVerdict}>
     */
    protected function answers() : array
    {
        return [
            'true' => [true, GridRowVerdict::Allowed],
            'false' => [false, GridRowVerdict::Forbidden],
            'the number 1' => [1, GridRowVerdict::Forbidden],
            'the text 1' => ['1', GridRowVerdict::Forbidden],
            'null' => [null, GridRowVerdict::Forbidden],
        ];
    }

    /**
     * @param ArrayObject<int, string> $asked
     */
    private function verdict(ArrayObject $asked, bool $idIsValid, bool $visible, ?object $row, mixed $answer) : GridRowVerdict
    {
        return new GridRowAccessRule()->verdict(
            $idIsValid,
            function () use ($asked, $visible) : bool {
                $asked->append('visible');

                return $visible;
            },
            function (object $loaded) use ($asked, $answer, $row) : mixed {
                // the condition gets the row that was loaded
                assert($loaded === $row);
                $asked->append('condition');

                return $answer;
            },
            function () use ($asked, $row) : ?object {
                $asked->append('find');

                return $row;
            },
        );
    }
}
