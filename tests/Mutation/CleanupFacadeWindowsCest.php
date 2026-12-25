<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Model\Entity\FormAttemptEntity;
use App\Model\Entity\GeoIpCacheEntity;
use App\Model\Entity\UserActivationEntity;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Entity\UserEmailChangeRequestEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserLoginAttemptEntity;
use App\Model\Entity\UserPasswordRequestAttemptEntity;
use App\Model\Entity\UserPasswordRequestEntity;
use App\Model\Enum\FormAttemptType;
use App\Model\Facade\CleanupFacade;
use DateTimeImmutable;
use Tests\Support\MutationTester;

/**
 * Every table of the cleanup has its own window (CleanupFacade): attempts 30 days, activations 30 days, the cache of locations
 * 7 days, requests and tokens their own expiry. A row just inside the window stays, a row just outside goes, the report names
 * every table.
 *
 * Target: app/Model/Facade/CleanupFacade.php
 * Missed because: the old test looked at three of the eight tables and never at the report
 * Found: 2026-12-17 by `make infection`
 */
class CleanupFacadeWindowsCest
{
    public function everyTableKeepsWhatIsInsideItsWindowAndDeletesWhatIsOutside(MutationTester $I) : void
    {
        $keeper = $I->createUser('incleanwink');
        $leaver = $I->createUser('incleanwing');
        $tag = (string) random_int(100000, 999999);

        $windows = [['-29 days', true], ['-31 days', false]];

        foreach ($windows as [$when, $stays]) {
            $at = new DateTimeImmutable($when);
            $user = $stays ? $keeper : $leaver;

            $login = new UserLoginAttemptEntity(new DateTimeImmutable());
            $login->username = 'cleanwin' . $tag . ($stays ? 'k' : 'g');
            $login->ipAddress = '203.0.113.50';
            $login->createdAt = $at;
            $request = new UserPasswordRequestAttemptEntity(new DateTimeImmutable());
            $request->email = 'cleanwin' . $tag . ($stays ? 'k' : 'g') . '@example.com';
            $request->ipAddress = '203.0.113.50';
            $request->createdAt = $at;
            $form = new FormAttemptEntity(new DateTimeImmutable());
            $form->type = FormAttemptType::ActivationResend;
            $form->email = $request->email;
            $form->ipAddress = '203.0.113.50';
            $form->createdAt = $at;
            $activation = new UserActivationEntity(new DateTimeImmutable());
            $activation->user = $user;
            $activation->activationKeyHash = hash('sha256', 'win' . $tag . $when);
            $activation->validUntil = $at;

            $rows = [$login, $request, $form, $activation];

            foreach ($rows as $row) {
                $I->em()->persist($row);
            }

            $cache = new GeoIpCacheEntity(new DateTimeImmutable());
            $cache->ipAddress = $stays ? '198.51.100.201' : '198.51.100.202';
            $cache->countryCode = 'CZ';
            $cache->city = 'Brno';
            $cache->createdAt = new DateTimeImmutable('-60 days');
            $cache->updatedAt = new DateTimeImmutable($stays ? '-6 days' : '-8 days');
            $I->em()->persist($cache);

            $expiry = new DateTimeImmutable($stays ? '+1 hour' : '-1 hour');
            $passwordRequest = new UserPasswordRequestEntity(new DateTimeImmutable());
            $passwordRequest->user = $user;
            $passwordRequest->forgetKeyHash = hash('sha256', 'pw' . $tag . $when);
            $passwordRequest->validUntil = $expiry;
            $emailRequest = new UserEmailChangeRequestEntity(new DateTimeImmutable());
            $emailRequest->user = $user;
            $emailRequest->newEmail = 'cleanwin' . $tag . ($stays ? 'k' : 'g') . 'new@example.com';
            $emailRequest->tokenHash = hash('sha256', 'em' . $tag . $when);
            $emailRequest->cancelTokenHash = hash('sha256', 'emc' . $tag . $when);
            $emailRequest->validUntil = $expiry;
            $token = new UserAutoLoginEntity(new DateTimeImmutable());
            $token->user = $user;
            $token->seriesHash = hash('sha256', 'seriestok' . $tag . $when);
            $token->tokenHash = hash('sha256', 'tok' . $tag . $when);
            $token->ipAddress = '203.0.113.51';
            $token->validUntil = $expiry;

            $rowsList = [$passwordRequest, $emailRequest, $token];

            foreach ($rowsList as $row) {
                $I->em()->persist($row);
            }
        }

        $never = $I->createUser('incleannever', false);
        $abandoned = new UserActivationEntity(new DateTimeImmutable());
        $abandoned->user = $never;
        $abandoned->activationKeyHash = hash('sha256', 'never' . $tag);
        $abandoned->validUntil = new DateTimeImmutable('-31 days');
        $I->em()->persist($abandoned);
        $I->em()->flush();

        $report = $I->grabService(CleanupFacade::class)->cleanUp();

        $I->assertSame(
            [
                'accounts never activated',
                'login attempts',
                'password reset attempts',
                'form attempts',
                'password reset requests',
                'e-mail change requests',
                'stay logged in tokens',
                'activations',
                'geo ip cache',
            ],
            array_keys($report),
        );

        foreach ($report as $what => $deleted) {
            $I->assertGreaterThanOrEqual(1, $deleted, 'Nothing was reported deleted for ' . $what . '.');
        }

        $I->em()->clear();
        $keeperId = $keeper->id;
        $leaverId = $leaver->id;
        $I->assertSame(1, $I->em()->getRepository(UserLoginAttemptEntity::class)->count(['username' => 'cleanwin' . $tag . 'k']));
        $I->assertSame(0, $I->em()->getRepository(UserLoginAttemptEntity::class)->count(['username' => 'cleanwin' . $tag . 'g']));
        $I->assertSame(1, $I->em()->getRepository(UserPasswordRequestAttemptEntity::class)->count(['email' => 'cleanwin' . $tag . 'k@example.com']));
        $I->assertSame(0, $I->em()->getRepository(UserPasswordRequestAttemptEntity::class)->count(['email' => 'cleanwin' . $tag . 'g@example.com']));
        $I->assertSame(1, $I->em()->getRepository(FormAttemptEntity::class)->count(['email' => 'cleanwin' . $tag . 'k@example.com']));
        $I->assertSame(0, $I->em()->getRepository(FormAttemptEntity::class)->count(['email' => 'cleanwin' . $tag . 'g@example.com']));
        $I->assertSame(1, $I->em()->getRepository(UserActivationEntity::class)->count(['user' => $keeperId]), 'The activation inside 30 days goes.');
        $I->assertSame(0, $I->em()->getRepository(UserActivationEntity::class)->count(['user' => $leaverId]), 'The activation outside 30 days stays.');
        $I->assertSame(1, $I->em()->getRepository(GeoIpCacheEntity::class)->count(['ipAddress' => '198.51.100.201']));
        $I->assertSame(0, $I->em()->getRepository(GeoIpCacheEntity::class)->count(['ipAddress' => '198.51.100.202']));
        $I->assertSame(
            1,
            $I->em()->getRepository(UserPasswordRequestEntity::class)->count(['user' => $keeperId]),
            'A valid row of UserPasswordRequestEntity was deleted.'
        );
        $I->assertSame(
            0,
            $I->em()->getRepository(UserPasswordRequestEntity::class)->count(['user' => $leaverId]),
            'An expired row of UserPasswordRequestEntity stays.'
        );
        $I->assertSame(
            1,
            $I->em()->getRepository(UserEmailChangeRequestEntity::class)->count(['user' => $keeperId]),
            'A valid row of UserEmailChangeRequestEntity was deleted.'
        );
        $I->assertSame(
            0,
            $I->em()->getRepository(UserEmailChangeRequestEntity::class)->count(['user' => $leaverId]),
            'An expired row of UserEmailChangeRequestEntity stays.'
        );
        $I->assertSame(1, $I->em()->getRepository(UserAutoLoginEntity::class)->count(['user' => $keeperId]), 'A valid row of UserAutoLoginEntity was deleted.');
        $I->assertSame(0, $I->em()->getRepository(UserAutoLoginEntity::class)->count(['user' => $leaverId]), 'An expired row of UserAutoLoginEntity stays.');
        $I->assertNotNull($I->em()->getRepository(UserEntity::class)->find($keeperId));
    }

    public function aCacheRowNeverLookedUpAgainAgesByItsCreationTime(MutationTester $I) : void
    {
        $old = new GeoIpCacheEntity(new DateTimeImmutable());
        $old->ipAddress = '198.51.100.203';
        $old->countryCode = 'CZ';
        $old->city = 'Brno';
        $old->createdAt = new DateTimeImmutable('-8 days');
        $fresh = new GeoIpCacheEntity(new DateTimeImmutable());
        $fresh->ipAddress = '198.51.100.204';
        $fresh->countryCode = 'CZ';
        $fresh->city = 'Brno';
        $fresh->createdAt = new DateTimeImmutable('-6 days');
        $I->em()->persist($old);
        $I->em()->persist($fresh);
        $I->em()->flush();

        $I->grabService(CleanupFacade::class)->cleanUp();

        $I->em()->clear();
        $I->assertSame(0, $I->em()->getRepository(GeoIpCacheEntity::class)->count(['ipAddress' => '198.51.100.203']));
        $I->assertSame(1, $I->em()->getRepository(GeoIpCacheEntity::class)->count(['ipAddress' => '198.51.100.204']));
    }
}
