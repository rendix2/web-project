<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Core\IdentityFactory;
use App\Core\SessionIdentityService;
use App\Core\UsernameAndPasswordAuthenticator;
use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserLoginAttemptEntity;
use App\Model\Rule\LoginRule;
use App\Service\UserLoginAttemptCheckService;
use App\Service\UserPasswordService;
use ArrayObject;
use Codeception\Stub;
use DateTimeImmutable;
use Nette\Http\IRequest;
use Nette\Security\AuthenticationException;
use Nette\Security\Passwords;
use Tests\Support\MutationTester;
use Throwable;

/**
 * What the authenticator does around the check of the password, call by call (the collaborators are recording stubs, the users
 * and the database are real): an unknown username still costs a hash and counts as a failed attempt, a wrong password counts
 * too, a right password of an inactive account does not clear the attempts, a right one clears those of that username only and
 * saves a password hash made again.
 *
 * Target: app/Core/UsernameAndPasswordAuthenticator.php
 * Missed because: none of the calls around the check of the password (hash, logAttempt, clearAttempts, rehash + flush) was asserted
 * Found: 2026-12-17 by `make infection`
 */
class UsernameAndPasswordAuthenticatorCest
{
    public function anUnknownUsernameCostsHashAndCountsAsFailedAttempt(MutationTester $I) : void
    {
        $calls = $this->recorder();

        $error = $this->failure($I, $calls, 'nobody-' . random_int(100000, 999999), 'secret');

        $I->assertSame(UsernameAndPasswordAuthenticator::INVALID_CREDENTIALS, $error);
        $I->assertSame(['claim', 'hash', 'describe'], $this->names($calls), 'An unknown username must hash the password and count as an attempt.');
        $I->assertSame('secret', $this->argument($calls, 1, 1));
        $I->assertSame('203.0.113.40', $this->argument($calls, 0, 2));
    }

    public function aWrongPasswordCountsAsFailedAttemptAndHashesNothingNew(MutationTester $I) : void
    {
        $user = $I->createUser('inauthwrong');
        $calls = $this->recorder();

        $error = $this->failure($I, $calls, $user->username, 'wrong password', false);

        $I->assertSame(UsernameAndPasswordAuthenticator::INVALID_CREDENTIALS, $error);
        $I->assertSame(['claim', 'verify', 'describe'], $this->names($calls));
        $I->assertSame($user->username, $this->argument($calls, 0, 1));
    }

    public function anInactiveAccountWithTheRightPasswordSaysSoAndKeepsTheAttempts(MutationTester $I) : void
    {
        $user = $I->createUser('inauthinactive', false);
        $calls = $this->recorder();

        $error = $this->failure($I, $calls, $user->username, MutationTester::PASSWORD, true);

        $I->assertSame(UsernameAndPasswordAuthenticator::NOT_ACTIVE, $error);
        $I->assertSame(['claim', 'verify', 'release'], $this->names($calls), 'Nothing stays counted and nothing is cleared for an inactive account.');
    }

    public function theRightPasswordClearsTheAttemptsOfThatUsernameAndSavesRehashedPassword(MutationTester $I) : void
    {
        $user = $I->createUser('inauthright');
        $id = $user->id;
        $calls = $this->recorder();

        $identity = $this->authenticator($I, $calls, true, true)->authenticate($user->username, MutationTester::PASSWORD);

        $I->assertSame($id, $identity->getId());
        $I->assertSame(['claim', 'verify', 'clearAttempts', 'rehashIfNeeded'], $this->names($calls));
        $I->assertSame($user->username, $this->argument($calls, 2, 1));
        $I->em()->clear();
        $stored = $I->em()->getRepository(UserEntity::class)->find($id);
        $I->assertNotNull($stored);
        $I->assertSame('rehashed-by-the-test', $stored->password, 'A password hash made again was not saved.');
    }

    public function aPasswordThatNeedsNoNewHashIsNotRewritten(MutationTester $I) : void
    {
        $user = $I->createUser('inauthcurrent');
        $id = $user->id;
        $original = $user->password;
        $calls = $this->recorder();

        $this->authenticator($I, $calls, true, false)->authenticate($user->username, MutationTester::PASSWORD);

        $I->em()->clear();
        $I->assertSame($original, $I->em()->getRepository(UserEntity::class)->find($id)?->password);
        $I->assertSame(['claim', 'verify', 'clearAttempts', 'rehashIfNeeded'], $this->names($calls));
    }

    /**
     * @param ArrayObject<int, list<string>> $calls
     */
    private function failure(MutationTester $I, ArrayObject $calls, string $username, string $password, bool $verifies = false) : string
    {
        try {
            $this->authenticator($I, $calls, $verifies, false)->authenticate($username, $password);
        } catch (AuthenticationException $exception) {
            return $exception->getMessage();
        } catch (Throwable $exception) {
            $I->fail('Another exception: ' . $exception->getMessage());
        }

        $I->fail('The sign in was not refused.');
    }

    /**
     * @param ArrayObject<int, list<string>> $calls
     */
    private function authenticator(MutationTester $I, ArrayObject $calls, bool $verifies, bool $rehashes) : UsernameAndPasswordAuthenticator
    {
        return new UsernameAndPasswordAuthenticator(
            $I->grabService(EntityManagerDecorator::class),
            Stub::makeEmpty(
                Passwords::class,
                [
                    'hash' => static function (string $password) use ($calls) : string {
                        $calls->append(['hash', $password]);

                        return 'x';
                    },
                    'verify' => static function (string $password) use ($calls, $verifies) : bool {
                        $calls->append(['verify', $password]);

                        return $verifies;
                    },
                ],
            ),
            Stub::makeEmpty(
                UserLoginAttemptCheckService::class,
                [
                    'claim' => static function (string $username, string $ip) use ($calls) : UserLoginAttemptEntity {
                        $calls->append(['claim', $username, $ip]);

                        return new UserLoginAttemptEntity(new DateTimeImmutable());
                    },
                    'describe' => static function () use ($calls) : void {
                        $calls->append(['describe']);
                    },
                    'release' => static function () use ($calls) : void {
                        $calls->append(['release']);
                    },
                    'clearAttempts' => static function (string $username) use ($calls) : void {
                        $calls->append(['clearAttempts', $username]);
                    },
                ],
            ),
            Stub::makeEmpty(IRequest::class, ['getRemoteAddress' => '203.0.113.40']),
            $I->grabService(IdentityFactory::class),
            $I->grabService(SessionIdentityService::class),
            Stub::makeEmpty(
                UserPasswordService::class,
                [
                    'rehashIfNeeded' => static function (UserEntity $user, string $plain) use ($calls, $rehashes) : bool {
                        $calls->append(['rehashIfNeeded', $plain]);

                        if ($rehashes) {
                            $user->password = 'rehashed-by-the-test';
                        }

                        return $rehashes;
                    },
                ],
            ),
            new LoginRule(),
        );
    }

    /**
     * @return ArrayObject<int, list<string>>
     */
    private function recorder() : ArrayObject
    {
        return new ArrayObject();
    }

    /**
     * @param ArrayObject<int, list<string>> $calls
     * @return list<string>
     */
    private function names(ArrayObject $calls) : array
    {
        return array_values(array_map(static fn (array $call) : string => $call[0], $calls->getArrayCopy()));
    }

    /**
     * @param ArrayObject<int, list<string>> $calls
     */
    private function argument(ArrayObject $calls, int $call, int $position) : string
    {
        return $calls->offsetGet($call)[$position] ?? '';
    }
}
