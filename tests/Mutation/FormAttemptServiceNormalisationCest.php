<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Model\Entity\FormAttemptEntity;
use App\Model\Enum\FormAttemptType;
use App\Service\FormAttemptService;
use Tests\Support\MutationTester;

/**
 * The e-mail of an attempt is one key however it is typed: trimmed and lower cased as UTF-8 (`Á` is `á`), when it is logged, cleared and asked.
 *
 * Target: app/Service/FormAttemptService.php
 * Missed because: the tests used plain lower case ASCII addresses without spaces
 * Found: 2026-12-18 by `make infection`
 */
class FormAttemptServiceNormalisationCest
{
    private const string TYPED = '  Ákos.Čech@Example.COM  ';

    private const string KEY = 'ákos.čech@example.com';

    public function _after(MutationTester $I) : void
    {
        // no user owns this address: CleanupTestData would not find the rows
        $I->em()
            ->createQueryBuilder()
            ->delete(FormAttemptEntity::class, '_attempt')
            ->where('_attempt.email = :email')
            ->setParameter('email', self::KEY)
            ->getQuery()
            ->execute();
    }

    public function anAttemptIsStoredUnderTheTrimmedLowerCasedAddress(MutationTester $I) : void
    {
        $service = $I->grabService(FormAttemptService::class);

        $service->log(FormAttemptType::CurrentPassword, self::TYPED, '127.0.0.9');

        $rows = $I->em()->getRepository(FormAttemptEntity::class)->findBy(['email' => self::KEY]);
        $I->assertCount(1, $rows);
        $I->assertSame(self::KEY, $rows[0]->email);
        $I->assertSame(FormAttemptType::CurrentPassword, $rows[0]->type);
        $I->assertSame('127.0.0.9', $rows[0]->ipAddress);
    }

    public function everyWritingOfTheAddressCountsTowardsTheSameLimit(MutationTester $I) : void
    {
        $service = $I->grabService(FormAttemptService::class);
        $type = FormAttemptType::CurrentPassword;

        for ($i = 0; $i < $type->maxAttempts() - 1; $i++) {
            $service->log($type, self::KEY, '127.0.0.9');
        }

        $I->assertFalse($service->isEmailBlocked($type, self::TYPED), 'Blocked one attempt early.');

        $service->log($type, self::TYPED, '127.0.0.9');

        // the last attempt was typed with spaces and capitals: all of them are one address
        $I->assertTrue($service->isEmailBlocked($type, self::KEY));
        $I->assertTrue($service->isEmailBlocked($type, self::TYPED));
        $I->assertTrue($service->isEmailBlocked($type, '  ÁKOS.ČECH@EXAMPLE.COM'));
        $I->assertFalse($service->isEmailBlocked($type, 'another.address@example.com'));
        $I->assertFalse($service->isEmailBlocked(FormAttemptType::ActivationResend, self::TYPED), 'Another form shares the counter.');

        // clearing with another writing of the address clears them all
        $service->clear($type, self::TYPED);

        $I->assertFalse($service->isEmailBlocked($type, self::KEY));
        $I->assertSame(0, $I->em()->getRepository(FormAttemptEntity::class)->count(['email' => self::KEY]));
    }
}
