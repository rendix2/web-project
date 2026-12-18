<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Service\EmailChangeException;
use Tests\Support\MutationTester;

/**
 * The exception of a refused change of the e-mail: the reason is kept as it is and the message names it after a fixed prefix.
 *
 * Target: app/Service/EmailChangeException.php
 * Missed because: the tests read only `reason`, nobody read the message (it goes to the log)
 * Found: 2026-12-18 by `make infection`
 */
class EmailChangeExceptionCest
{
    public function theMessageIsThePrefixAndTheReason(MutationTester $I) : void
    {
        $exception = new EmailChangeException('taken');

        $I->assertSame('taken', $exception->reason);
        $I->assertSame('E-mail change refused: taken', $exception->getMessage());
    }

    public function anotherReasonMakesAnotherMessage(MutationTester $I) : void
    {
        $exception = new EmailChangeException('invalid');

        $I->assertSame('invalid', $exception->reason);
        $I->assertSame('E-mail change refused: invalid', $exception->getMessage());
    }
}
