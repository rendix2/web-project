<?php declare(strict_types=1);

namespace Tests\Unit\Model\Rule;

use App\Model\Enum\AccessVerdict;
use App\Model\Rule\PresenterAccessRule;
use ArrayObject;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Tests\Support\UnitTester;

/**
 * PresenterAccessRule: the order of the guard of a presenter - forward, the notice of a changed password, the login, the permissions.
 */
class PresenterAccessRuleCest
{
    /**
     * @param Example<int, bool|list<string>|string> $example
     */
    #[DataProvider('cases')]
    public function theFactsGiveTheVerdict(UnitTester $I, Example $example) : void
    {
        $isForward = $example[0];
        $notice = $example[1];
        $requiresLogin = $example[2];
        $resources = $example[3];
        $signedIn = $example[4];
        $allowed = $example[5];
        assert(is_bool($isForward) && is_bool($notice) && is_bool($requiresLogin) && is_bool($signedIn));
        $resources = $this->strings($resources);
        $allowed = $this->strings($allowed);
        $verdict = new PresenterAccessRule()->verdict(
            $isForward,
            fn () : bool => $notice,
            $requiresLogin,
            $resources,
            fn () : bool => $signedIn,
            fn (string $resource) : bool => in_array($resource, $allowed, true),
        );

        $I->assertSame($example[6], $verdict->name, json_encode([$isForward, $notice, $requiresLogin, $resources, $signedIn, $allowed]));
    }

    public function aForwardNeverTakesTheNoticeOutOfTheSession(UnitTester $I) : void
    {
        /** @var ArrayObject<int, string> $asked */
        $asked = new ArrayObject();

        $verdict = new PresenterAccessRule()->verdict(
            true,
            function () use ($asked) : bool {
                $asked[] = 'notice';

                return true;
            },
            true,
            ['users'],
            fn () : bool => false,
            fn () : bool => false,
        );

        $I->assertSame(AccessVerdict::Pass, $verdict);
        $I->assertCount(0, $asked);
    }

    public function publicPresenterNeverAsksWhetherUserIsSignedIn(UnitTester $I) : void
    {
        /** @var ArrayObject<int, string> $asked */
        $asked = new ArrayObject();

        $verdict = new PresenterAccessRule()->verdict(
            false,
            fn () : bool => false,
            false,
            [],
            function () use ($asked) : bool {
                $asked[] = 'signedIn';

                return false;
            },
            static fn () : bool => false,
        );

        $I->assertSame(AccessVerdict::Pass, $verdict);
        $I->assertCount(0, $asked, 'Asking starts the session of a visitor of a public page.');
    }

    public function theAuthorizatorIsAskedOnlyUntilTheFirstRefusal(UnitTester $I) : void
    {
        /** @var ArrayObject<int, string> $asked */
        $asked = new ArrayObject();

        $verdict = new PresenterAccessRule()->verdict(
            false,
            fn () : bool => false,
            false,
            ['users', 'roles', 'mails'],
            fn () : bool => true,
            function (string $resource) use ($asked) : bool {
                $asked[] = $resource;

                return $resource !== 'roles';
            },
        );

        $I->assertSame(AccessVerdict::Forbidden, $verdict);
        $I->assertSame(['users', 'roles'], $asked->getArrayCopy());
    }

    public function aVisitorIsNeverAskedAboutPermissions(UnitTester $I) : void
    {
        /** @var ArrayObject<int, string> $asked */
        $asked = new ArrayObject();

        $verdict = new PresenterAccessRule()->verdict(
            false,
            fn () : bool => false,
            false,
            ['users'],
            fn () : bool => false,
            function (string $resource) use ($asked) : bool {
                $asked[] = $resource;

                return true;
            },
        );

        $I->assertSame(AccessVerdict::LoginRequired, $verdict);
        $I->assertCount(0, $asked);
    }

    /**
     * forward, notice, requiresLogin, resources, signedIn, allowed resources, verdict
     *
     * @return array<string, array{0: bool, 1: bool, 2: bool, 3: list<string>, 4: bool, 5: list<string>, 6: string}>
     */
    protected function cases() : array
    {
        return [
            'a public page' => [false, false, false, [], false, [], 'Pass'],
            'a public page for a signed in user' => [false, false, false, [], true, [], 'Pass'],
            'a forward' => [true, false, true, ['users'], false, [], 'Pass'],
            'the notice before a public page' => [false, true, false, [], false, [], 'PasswordChanged'],
            'the notice before the login requirement' => [false, true, true, [], false, [], 'PasswordChanged'],
            'the notice for a signed in user' => [false, true, true, ['users'], true, ['users'], 'PasswordChanged'],
            'a login is required of a visitor' => [false, false, true, [], false, [], 'LoginRequired'],
            'a permission requires the login too' => [false, false, false, ['users'], false, ['users'], 'LoginRequired'],
            'a signed in user where a login is enough' => [false, false, true, [], true, [], 'Pass'],
            'the permission is there' => [false, false, false, ['users'], true, ['users'], 'Pass'],
            'the permission is missing' => [false, false, false, ['users'], true, [], 'Forbidden'],
            'one of two permissions is missing' => [false, false, true, ['users', 'roles'], true, ['users'], 'Forbidden'],
            'both permissions are there' => [false, false, true, ['users', 'roles'], true, ['users', 'roles'], 'Pass'],
        ];
    }

    /**
     * @return list<string>
     */
    private function strings(mixed $value) : array
    {
        assert(is_array($value));
        $strings = [];

        foreach ($value as $item) {
            assert(is_string($item));
            $strings[] = $item;
        }

        return $strings;
    }
}
