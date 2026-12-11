<?php declare(strict_types=1);

namespace Tests\Integration;

use App\ConsoleModule\Commands\CleanupCommand;
use App\Core\AutoLoginTokenService;
use App\Model\Entity\UserActivationEntity;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Entity\UserPasswordRequestEntity;
use DateTimeImmutable;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\Support\IntegrationTester;

class CleanupFacadeCest
{
    public function theCommandDeletesOnlyWhatHasExpired(IntegrationTester $I) : void
    {
        $user = $I->createUser('incleanup');
        $tokens = $I->grabService(AutoLoginTokenService::class);
        $tokens->issue($user, '127.0.0.1', null, null);
        $tokens->issue($user, '127.0.0.2', null, null);

        $expired = $I->em()
            ->getRepository(UserAutoLoginEntity::class)
            ->findOneBy(
                [
                    'user' => $user->id,
                    'ipAddress' => '127.0.0.1',
                ],
            );
        $I->assertNotNull($expired);
        $expired->validUntil = new DateTimeImmutable('-1 minute');

        $request = new UserPasswordRequestEntity(new DateTimeImmutable());
        $request->user = $user;
        $request->forgetKeyHash = hash('sha256', 'cleanup' . $user->id);
        $request->validUntil = new DateTimeImmutable('-1 minute');
        $I->em()->persist($request);

        // expired a day ago: kept, a new activation e-mail must still be possible
        $activation = new UserActivationEntity(new DateTimeImmutable());
        $activation->user = $user;
        $activation->activationKeyHash = hash('sha256', 'cleanup' . $user->id);
        $activation->validUntil = new DateTimeImmutable('-1 day');
        $I->em()->persist($activation);
        $I->em()->flush();

        $tester = new CommandTester($I->grabService(CleanupCommand::class));
        $I->assertSame(0, $tester->execute([]), $tester->getDisplay());

        $I->em()->clear();
        $I->assertSame(1, $I->em()->getRepository(UserAutoLoginEntity::class)->count(['user' => $user->id]));
        $I->assertSame(0, $I->em()->getRepository(UserPasswordRequestEntity::class)->count(['user' => $user->id]));
        $I->assertSame(1, $I->em()->getRepository(UserActivationEntity::class)->count(['user' => $user->id]));
    }
}
