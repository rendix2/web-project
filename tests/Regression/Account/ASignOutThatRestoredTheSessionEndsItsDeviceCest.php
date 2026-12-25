<?php declare(strict_types=1);

namespace Tests\Regression\Account;

use App\Core\AutoLoginService;
use App\Core\AutoLoginTokenService;
use App\Core\IdentityFactory;
use App\Model\Entity\UserAutoLoginEntity;
use Codeception\Stub;
use Nette\Application\UI\Presenter;
use Nette\Http\IRequest;
use Nette\Http\IResponse;
use Nette\Security\User;
use Nette\Security\UserStorage;
use Tests\Support\RegressionTester;

/**
 * Symptom: a sign out posted after the session had expired left the "stay logged in" record alive.
 * Cause: the same request first restored the session by the cookie, which replaced the token; the sign out then deleted the record
 * by the hash of the OLD cookie and found nothing.
 * Fix: the record of the signed in device (its id in the identity) is deleted too.
 * Found: 2026-12-25
 * Fails without the fix: the record is still there.
 */
class ASignOutThatRestoredTheSessionEndsItsDeviceCest
{
    public function theRecordIsGone(RegressionTester $I) : void
    {
        $user = $I->createUser('signoutrestored');
        $tokens = $I->grabService(AutoLoginTokenService::class);
        $cookie = $tokens->issue($user, '127.0.0.1', null, null);
        $record = $tokens->find($cookie);
        $I->assertNotNull($record);
        $id = $record->id;
        // what tryLogin() of the very request did: a new token, the identity bound to the record
        $tokens->rotate($record, $cookie);
        $identity = $I->grabService(IdentityFactory::class)->create($user, $id);

        $storage = Stub::makeEmpty(UserStorage::class, ['getState' => [true, $identity, null]]);
        // getHttpRequest() / getUser() are final: the collaborators go in by injectPrimary()
        $presenter = new class extends Presenter {
        };
        $presenter->injectPrimary(
            Stub::makeEmpty(IRequest::class, ['getCookie' => $cookie]),
            Stub::makeEmpty(IResponse::class),
            null,
            null,
            null,
            new User($storage),
        );
        $I->grabService(AutoLoginService::class)->forget($presenter);

        $I->em()->clear();
        $I->assertNull($I->em()->find(UserAutoLoginEntity::class, $id));
    }
}
