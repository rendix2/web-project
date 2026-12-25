<?php declare(strict_types=1);

namespace Tests\Regression\Account;

use App\Core\AutoLoginTokenService;
use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Rule\AutoLoginTokenRule;
use App\Model\Rule\ExpiryRule;
use App\Model\Rule\LinkStateRule;
use DateTimeImmutable;
use Tests\Support\Clock\FixedClock;
use Tests\Support\RegressionTester;
use Tracy\ILogger;

/**
 * Symptom: who stole a "stay logged in" cookie and used it first stayed signed in for good; the owner only lost their sign in.
 * Cause: every use moved the end of validity 30 days on, and a replaced token was simply unknown.
 * Fix: a record has a series: an old token of it used after the grace of 30 seconds ends the record, and no record lives longer
 * than 90 days.
 * Found: 2026-12-25
 * Fails without the fix: the new token still works after the old one came back, and a record three years old is valid.
 */
class AStolenStayLoggedInCookieDoesNotLiveForEverCest
{
    public function anOldTokenThatComesBackEndsTheRecord(RegressionTester $I) : void
    {
        $user = $I->createUser('stolencookie');
        // whole seconds: the column keeps no fraction
        $start = new DateTimeImmutable('2030-01-01 12:00:00');
        $clock = new FixedClock($start);
        $tokens = $this->tokens($I, $clock);
        $first = $tokens->issue($user, '127.0.0.1', null, null);
        $record = $tokens->find($first);
        $I->assertNotNull($record);
        $second = $tokens->rotate($record, $first);
        $I->assertNotNull($second);

        // a request that was on its way with the old cookie
        $clock->moveTo($start->modify('+30 seconds'));
        $I->assertNotNull($tokens->find($first));
        $I->assertNotNull($tokens->find($second));

        $clock->moveTo($start->modify('+31 seconds'));
        $I->assertNull($tokens->find($first));
        $I->assertNull($tokens->find($second), 'The record lives on after its old token came back.');
    }

    public function noRecordLivesLongerThanNinetyDays(RegressionTester $I) : void
    {
        $user = $I->createUser('oldcookie');
        $start = new DateTimeImmutable();
        $clock = new FixedClock($start);
        $tokens = $this->tokens($I, $clock);
        $cookie = $tokens->issue($user, '127.0.0.1', null, null);

        $days = [25, 50, 75];

        foreach ($days as $day) {
            $clock->moveTo($start->modify('+' . $day . ' days'));
            $record = $tokens->find($cookie);
            $I->assertNotNull($record, 'Day ' . $day);
            $cookie = $tokens->rotate($record, $cookie);
            $I->assertNotNull($cookie);
        }

        $clock->moveTo($start->modify('+90 days +1 second'));
        $I->assertNull($tokens->find($cookie));
        $I->assertSame(0, $I->em()->getRepository(UserAutoLoginEntity::class)->count(['user' => $user->id]));
    }

    private function tokens(RegressionTester $I, FixedClock $clock) : AutoLoginTokenService
    {
        return new AutoLoginTokenService(
            $I->grabService(EntityManagerDecorator::class),
            $clock,
            new ExpiryRule(),
            new LinkStateRule(),
            new AutoLoginTokenRule(),
            $I->grabService(ILogger::class),
        );
    }
}
