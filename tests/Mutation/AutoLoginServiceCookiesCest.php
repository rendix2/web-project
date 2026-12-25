<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Core\AutoLoginAuthenticator;
use App\Core\AutoLoginService;
use App\Core\AutoLoginTokenService;
use App\Core\IdentityFactory;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Entity\UserEntity;
use App\Model\Rule\AutoLoginRule;
use App\Service\BrowserNameService;
use App\Service\LoginLogService;
use ArrayObject;
use Codeception\Stub;
use Doctrine\DBAL\Exception\InvalidArgumentException;
use Nette\Application\Application;
use Nette\Application\Request;
use Nette\Application\UI\Presenter;
use Nette\Http\IRequest;
use Nette\Http\IResponse;
use Nette\Http\Session;
use Nette\Security\AuthenticationException;
use Nette\Security\IIdentity;
use Nette\Security\SimpleIdentity;
use Nette\Security\User;
use Nette\Security\UserStorage;
use Tests\Support\Logger\CollectingLogger;
use Tests\Support\MutationTester;
use Tracy\ILogger;

/**
 * What AutoLoginService does to the cookie and the identity: it is the only place that touches the "stay logged in" cookie
 * (AGENTS.md), so every call is recorded here and checked - the cookie name, the token, the 30 days, the delete, and the branches
 * of keepSignedIn() / tryLogin() / login(). The HTTP response, the request and the user are stubs that record, the tokens, the
 * identities and the database are real.
 *
 * Target: app/Core/AutoLoginService.php
 * Missed because: no test looked at the cookie itself: removing setCookie / the token / the 30 days / the delete went unnoticed (20 mutants)
 * Found: 2026-12-17 by `make infection`
 */
class AutoLoginServiceCookiesCest
{
    public function rememberSetsTheCookieOfTheNewTokenForThirtyDaysAndBindsTheDevice(MutationTester $I) : void
    {
        $user = $I->createUser('inremember');
        $identity = $I->grabService(IdentityFactory::class)->create($user);
        $cookies = $this->recorder();
        $presenter = $this->presenter($cookies, null, $this->signedInUser($identity));

        $this->service($I, $this->response($cookies), $this->request(null), $this->userStub([false, null, null], $this->recorder()))
            ->remember(
                $presenter,
                $user,
                '127.0.0.1',
                'CZ'
            );

        $I->assertCount(1, $cookies);
        [$name, $token, $lifetime] = $this->cookie($cookies, 0);
        $I->assertSame(AutoLoginAuthenticator::COOKIE_NAME, $name);
        $I->assertSame('30 days', $lifetime);
        $entity = $I->grabService(AutoLoginTokenService::class)->find($token);
        $I->assertNotNull($entity, 'The cookie does not hold a token of the database.');
        $I->assertSame($user->id, $entity->user->id);
        $I->assertSame($entity->id, $this->device($identity), 'The identity is not tied to its record.');
    }

    public function aTokenThatCannotBeRevokedIsLoggedAndTheCookieIsDeletedAnyway(MutationTester $I) : void
    {
        $tokens = Stub::make(
            AutoLoginTokenService::class,
            [
                'revoke' => static function () : never {
                    throw new InvalidArgumentException('The database is gone.');
                },
            ],
        );
        $logger = new CollectingLogger();
        $cookies = $this->recorder();
        $service = $this->service(
            $I,
            $this->response($cookies),
            $this->request(null),
            $this->userStub([false, null, null], $this->recorder()),
            $tokens,
            $logger,
        );

        $service->forget($this->presenter($cookies, 'a-token', null));

        $I->assertSame([ILogger::EXCEPTION . ': The database is gone.'], $logger->logged());
        $I->assertCount(1, $cookies);
        $I->assertSame([AutoLoginAuthenticator::COOKIE_NAME, 'deleted'], $cookies[0]);
    }

    public function theNoticeOfChangedPasswordIsSaidOnce(MutationTester $I) : void
    {
        $section = $I->grabService(Session::class)->getSection(AutoLoginService::NOTICE_SECTION);
        $section->remove(AutoLoginService::PASSWORD_CHANGED);
        $service = $I->grabService(AutoLoginService::class);

        $I->assertFalse($service->pullPasswordChangedNotice(), 'A notice that nobody left.');

        $section->set(AutoLoginService::PASSWORD_CHANGED, true);

        $I->assertTrue($service->pullPasswordChangedNotice());
        $I->assertFalse($service->pullPasswordChangedNotice(), 'The notice is said twice.');
    }

    public function forgetRevokesTheTokenAndDeletesTheCookie(MutationTester $I) : void
    {
        $user = $I->createUser('inforget');
        $tokens = $I->grabService(AutoLoginTokenService::class);
        $token = $tokens->issue($user, '127.0.0.1', null, null);
        $cookies = $this->recorder();
        $service = $this->service($I, $this->response($cookies), $this->request(null), $this->userStub([false, null, null], $this->recorder()));

        $service->forget($this->presenter($cookies, $token, null));

        $I->assertSame([[AutoLoginAuthenticator::COOKIE_NAME, 'deleted']], $cookies->getArrayCopy());
        $I->assertNull($tokens->find($token), 'The token of the logged out device still works.');

        $cookies->exchangeArray([]);
        $service->forget($this->presenter($cookies, null, null));

        $I->assertSame([[AutoLoginAuthenticator::COOKIE_NAME, 'deleted']], $cookies->getArrayCopy(), 'A visitor without the cookie is not logged out.');
    }

    public function keepSignedInRefreshesTheIdentityAndTheSessionAndEndsTheOldRecord(MutationTester $I) : void
    {
        $user = $I->createUser('inkeep');
        $identities = $I->grabService(IdentityFactory::class);
        $identity = $identities->create($user, 7);
        $user->password = 'a-new-hash-of-the-new-password';
        $regenerated = $this->recorder();
        $presenter = $this->presenter($this->recorder(), null, $this->signedInUser($identity), $regenerated);
        $I->assertFalse($identities->isCurrent($identity, $user), 'The password change is not seen by the identity.');

        $this->service($I, $this->response($this->recorder()), $this->request(null), $this->userStub([false, null, null], $this->recorder()))
            ->keepSignedIn(
                $presenter,
                $user,
                null
            );

        $I->assertTrue($identities->isCurrent($identity, $user), 'The identity was not refreshed to the new password.');
        $I->assertNull($this->device($identity), 'The record of the old device stays tied to the identity.');
        $I->assertCount(1, $regenerated, 'The session id was not regenerated.');
    }

    public function keepSignedInRemembersTheDeviceAgainOnlyForTheSameUser(MutationTester $I) : void
    {
        $user = $I->createUser('inkeepown');
        $other = $I->createUser('inkeepother');
        $tokens = $I->grabService(AutoLoginTokenService::class);
        $remembered = $tokens->find($tokens->issue($user, '10.0.0.1', 'DE', null));
        $I->assertNotNull($remembered);
        $identity = $I->grabService(IdentityFactory::class)->create($user, $remembered->id);
        $cookies = $this->recorder();
        $presenter = $this->presenter($cookies, null, $this->signedInUser($identity));
        $service = $this->service($I, $this->response($cookies), $this->request(null), $this->userStub([false, null, null], $this->recorder()));

        $service->keepSignedIn($presenter, $user, $remembered);

        $I->assertCount(1, $cookies, 'The device is not remembered with a new token.');
        $I->assertSame('30 days', $this->cookie($cookies, 0)[2]);
        $newToken = $tokens->find($this->cookie($cookies, 0)[1]);
        $I->assertNotNull($newToken);
        $I->assertSame('10.0.0.1', $newToken->ipAddress, 'The new token does not keep the address of the old one.');
        $I->assertSame($newToken->id, $this->device($identity));

        $cookies->exchangeArray([]);
        $service->keepSignedIn($presenter, $user, $this->foreignRecord($I, $other));

        $I->assertCount(0, $cookies, 'The record of ANOTHER user was used to remember this device.');
    }

    public function keepSignedInLeavesAnotherOrAnonymousVisitorAlone(MutationTester $I) : void
    {
        $user = $I->createUser('inkeepanon');
        $other = $I->createUser('inkeepsomeone');
        $identities = $I->grabService(IdentityFactory::class);
        $identity = $identities->create($user, 3);
        $user->password = 'another-new-hash';
        $regenerated = $this->recorder();
        $service = $this->service($I, $this->response($this->recorder()), $this->request(null), $this->userStub([false, null, null], $this->recorder()));

        $service->keepSignedIn($this->presenter($this->recorder(), null, $this->signedInUser($identity, false), $regenerated), $user, null);
        $service->keepSignedIn($this->presenter($this->recorder(), null, $this->signedInUser($identities->create($other)), $regenerated), $user, null);

        $I->assertCount(0, $regenerated, 'The session of a visitor that is not this user was touched.');
        $I->assertFalse($identities->isCurrent($identity, $user));
        $I->assertSame(3, $this->device($identity));
    }

    public function aSessionTheIdentityHandlerRefusedIsLoggedOutWithItsCookie(MutationTester $I) : void
    {
        $user = $I->createUser('inrefused');
        $token = $I->grabService(AutoLoginTokenService::class)->issue($user, '127.0.0.1', null, null);
        $cookies = $this->recorder();
        $calls = $this->recorder();
        $stub = $this->userStub([true, null, null], $calls);

        $this->service($I, $this->response($cookies), $this->request($token), $stub)
            ->tryLogin(
                Stub::makeEmpty(Application::class),
                new Request('Web:Home', 'GET')
            );

        $I->assertSame([['logout', true]], $calls->getArrayCopy(), 'The refused session is not forgotten (and the cookie must not log it in again).');
        $I->assertSame([[AutoLoginAuthenticator::COOKIE_NAME, 'deleted']], $cookies->getArrayCopy());
    }

    public function loginTakesTheCookieAndReplacesItByNewToken(MutationTester $I) : void
    {
        $user = $I->createUser('inlogincookie');
        $tokens = $I->grabService(AutoLoginTokenService::class);
        $token = $tokens->issue($user, '127.0.0.1', null, null);
        $cookies = $this->recorder();
        $calls = $this->recorder();

        $loggedIn = $this->service($I, $this->response($cookies), $this->request($token), $this->userStub([false, null, null], $calls))->login();

        $I->assertTrue($loggedIn);
        $I->assertSame([['login', $token]], $calls->getArrayCopy());
        $I->assertCount(1, $cookies);
        [$name, $newToken, $lifetime] = $this->cookie($cookies, 0);
        $I->assertSame(AutoLoginAuthenticator::COOKIE_NAME, $name);
        $I->assertSame('30 days', $lifetime);
        $I->assertNotSame($token, $newToken, 'The used token was not replaced.');
        $I->assertNotNull($tokens->find($newToken));
    }

    public function loginWithoutCookieOrWithBadOneLogsNobodyIn(MutationTester $I) : void
    {
        $cookies = $this->recorder();
        $calls = $this->recorder();

        $I->assertFalse($this->service($I, $this->response($cookies), $this->request(null), $this->userStub([false, null, null], $calls))->login());
        $I->assertCount(0, $calls, 'A visitor without the cookie is looked up.');
        $I->assertCount(0, $cookies);

        $refusing = $this->userStub([false, null, null], $calls, true);
        $I->assertFalse($this->service($I, $this->response($cookies), $this->request('not-a-token'), $refusing)->login());
        $I->assertSame([[AutoLoginAuthenticator::COOKIE_NAME, 'deleted']], $cookies->getArrayCopy(), 'A cookie that does not work is not deleted.');
    }

    public function forgetEndsTheRecordOfTheDeviceAlsoWithoutItsCookie(MutationTester $I) : void
    {
        $user = $I->createUser('inforgetdevice');
        $record = $this->foreignRecord($I, $user);
        $identity = $I->grabService(IdentityFactory::class)->create($user, $record->id);
        $service = $this->service($I, $this->response($this->recorder()), $this->request(null), $this->userStub([false, null, null], $this->recorder()));

        $service->forget($this->presenter($this->recorder(), null, $this->signedInUser($identity)));

        $I->assertSame(0, $I->em()->getRepository(UserAutoLoginEntity::class)->count(['user' => $user->id]));
    }

    public function theSessionThatSignedOthersOutTakesTheNewKeyAndNewSessionId(MutationTester $I) : void
    {
        $user = $I->createUser('inkeepthis');
        $identities = $I->grabService(IdentityFactory::class);
        $identity = $identities->create($user, null);
        $user->newSessionKey();
        $regenerated = $this->recorder();
        $presenter = $this->presenter($this->recorder(), null, $this->signedInUser($identity), $regenerated);
        $I->assertFalse($identities->hasCurrentSessionKey($identity, $user));

        $this->service($I, $this->response($this->recorder()), $this->request(null), $this->userStub([false, null, null], $this->recorder()))
            ->keepThisSession(
                $presenter,
                $user
            );

        $I->assertTrue($identities->hasCurrentSessionKey($identity, $user));
        $I->assertCount(1, $regenerated);
    }

    public function noRecordIsMadeWhenThePasswordChangedInTheDatabaseMeanwhile(MutationTester $I) : void
    {
        $user = $I->createUser('inremstale');
        $identity = $I->grabService(IdentityFactory::class)->create($user, null);
        $cookies = $this->recorder();
        $I->em()
            ->createQueryBuilder()
            ->update(UserEntity::class, '_user')
            ->set('_user.password', ':password')
            ->setParameter('password', 'changed-by-another-request')
            ->where('_user.id = :id')
            ->setParameter('id', $user->id)
            ->getQuery()
            ->execute();

        $this->service($I, $this->response($cookies), $this->request(null), $this->userStub([false, null, null], $this->recorder()))
            ->remember(
                $this->presenter($cookies, null, $this->signedInUser($identity)),
                $user,
                '127.0.0.1',
                null
            );

        $I->assertSame([], $cookies->getArrayCopy());
        $I->assertSame(0, $I->em()->getRepository(UserAutoLoginEntity::class)->count(['user' => $user->id]));
    }

    /**
     * @return ArrayObject<int, array<int, mixed>>
     */
    private function recorder() : ArrayObject
    {
        return new ArrayObject();
    }

    /**
     * One recorded setCookie(): the name, the value (the token) and the lifetime.
     *
     * @param ArrayObject<int, array<int, mixed>> $cookies
     * @return array{0: string, 1: string, 2: mixed}
     */
    private function cookie(ArrayObject $cookies, int $index) : array
    {
        $name = $cookies[$index][0] ?? null;
        $value = $cookies[$index][1] ?? null;
        assert(is_string($name) && is_string($value));

        return [$name, $value, $cookies[$index][2] ?? null];
    }

    private function device(IIdentity $identity) : mixed
    {
        return $identity->getData()[IdentityFactory::DEVICE] ?? null;
    }

    private function service(
        MutationTester $I,
        IResponse $response,
        IRequest $request,
        User $user,
        ?AutoLoginTokenService $tokens = null,
        ?ILogger $logger = null,
    ) : AutoLoginService
    {
        return new AutoLoginService(
            $I->grabService(AutoLoginAuthenticator::class),
            $tokens ?? $I->grabService(AutoLoginTokenService::class),
            $I->grabService(BrowserNameService::class),
            $I->grabService(IdentityFactory::class),
            $user,
            $request,
            $response,
            $I->grabService(Session::class),
            $I->grabService(LoginLogService::class),
            $I->grabService(AutoLoginRule::class),
            $logger ?? $I->grabService(ILogger::class),
            $I->em(),
        );
    }

    /**
     * A response that records the cookies: [name, value, lifetime] of every setCookie(), [name, 'deleted'] of every deleteCookie().
     *
     * @param ArrayObject<int, array<int, mixed>> $cookies
     */
    private function response(ArrayObject $cookies) : IResponse
    {
        return Stub::makeEmpty(
            IResponse::class,
            [
                'setCookie' => function (string $name, string $value, mixed $time) use ($cookies) : IResponse {
                    $cookies->append([$name, $value, $time]);

                    return Stub::makeEmpty(IResponse::class);
                },
                'deleteCookie' => function (string $name) use ($cookies) : void {
                    $cookies->append([$name, 'deleted']);
                },
            ],
        );
    }

    private function request(?string $cookie) : IRequest
    {
        return Stub::makeEmpty(IRequest::class, ['getCookie' => $cookie]);
    }

    /**
     * @param ArrayObject<int, array<int, mixed>> $cookies
     * @param ArrayObject<int, array<int, mixed>>|null $regenerated
     */
    private function presenter(ArrayObject $cookies, ?string $cookie, ?User $user, ?ArrayObject $regenerated = null) : Presenter
    {
        $regenerated ??= $this->recorder();
        $session = Stub::makeEmpty(
            Session::class,
            [
                'regenerateId' => function () use ($regenerated) : void {
                    $regenerated->append([1]);
                },
            ],
        );

        // getHttpRequest() / getHttpResponse() / getSession() / getUser() are final: the collaborators go in by injectPrimary()
        $presenter = new class extends Presenter {
        };
        $presenter->injectPrimary(
            $this->request($cookie),
            $this->response($cookies),
            null,
            null,
            $session,
            $user ?? $this->userStub([false, null, null], $this->recorder())
        );

        return $presenter;
    }

    /**
     * The user of a presenter that is signed in (or not) with this identity in its storage.
     */
    private function signedInUser(SimpleIdentity $identity, bool $loggedIn = true) : User
    {
        return $this->userStub([$loggedIn, $identity, null], $this->recorder());
    }

    /**
     * A real Nette user over a storage with this state ([logged in, identity, reason]); the storage records what logout() clears
     * as ['logout', $clearIdentity] in $calls, login() is replaced: it records ['login', $token] and throws when $refuses.
     *
     * @param array{0: bool, 1: SimpleIdentity|null, 2: int|null} $state
     * @param ArrayObject<int, array<int, mixed>> $calls
     */
    private function userStub(array $state, ArrayObject $calls, bool $refuses = false) : User
    {
        $storage = Stub::makeEmpty(
            UserStorage::class,
            [
                'getState' => $state,
                'clearAuthentication' => function (bool $clearIdentity) use ($calls) : void {
                    $calls->append(['logout', $clearIdentity]);
                },
            ],
        );

        return Stub::construct(
            User::class,
            [$storage],
            [
                'login' => function (mixed $user) use ($calls, $refuses) : void {
                    $calls->append(['login', $user]);

                    if ($refuses) {
                        throw new AuthenticationException('refused');
                    }
                },
            ],
        );
    }

    private function foreignRecord(MutationTester $I, UserEntity $owner) : UserAutoLoginEntity
    {
        $tokens = $I->grabService(AutoLoginTokenService::class);
        $record = $tokens->find($tokens->issue($owner, '10.9.9.9', null, null));
        $I->assertNotNull($record);

        return $record;
    }
}
