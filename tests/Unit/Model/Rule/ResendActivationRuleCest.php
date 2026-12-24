<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Rule\ResendActivationRule;
use ArrayObject;
use stdClass;
use Tests\Support\UnitTester;

class ResendActivationRuleCest
{
    public function anInactiveAccountGetsItsWaitingActivationRenewed(UnitTester $I) : void
    {
        $waiting = new stdClass();

        $I->assertSame($waiting, new ResendActivationRule()->activationToRenew(false, fn () : stdClass => $waiting));
    }

    public function anInactiveAccountWithoutWaitingActivationGetsNothing(UnitTester $I) : void
    {
        $renewed = new ResendActivationRule()->activationToRenew(false, fn () : ?stdClass => $this->lookUp(null));

        $I->assertNull($renewed);
    }

    public function anActiveAccountIsNotEvenLookedUp(UnitTester $I) : void
    {
        $asked = new ArrayObject();
        $renewed = new ResendActivationRule()
            ->activationToRenew(
                true,
                function () use ($asked) : stdClass {
                    $asked->append(true);

                    return new stdClass();
                },
            );

        $I->assertNull($renewed);
        $I->assertCount(0, $asked, 'The activation of an active account was looked up.');
    }

    /**
     * A lookup typed as the one of the facade: what it finds is not known before it runs.
     */
    private function lookUp(?stdClass $stored) : ?stdClass
    {
        return $stored;
    }
}
