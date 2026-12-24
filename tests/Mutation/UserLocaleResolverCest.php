<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Core\Translation\UserLocaleResolver;
use App\Database\EntityManagerDecorator;
use Codeception\Stub;
use Contributte\Translation\Translator;
use LogicException;
use Nette\Security\User;
use Nette\Security\UserStorage;
use Tests\Support\MutationTester;

/**
 * A guest has no language of their own and the database is not asked for one.
 *
 * Target: app/Core/Translation/UserLocaleResolver.php
 * Missed because: without the early return the query of a guest finds nothing, the answer is the same and the query budgets have a spare one
 * Found: 2026-12-24 by `make infection`
 */
class UserLocaleResolverCest
{
    public function guestIsAnsweredWithoutQuery(MutationTester $I) : void
    {
        $em = Stub::make(
            EntityManagerDecorator::class,
            [
                'getRepository' => static function () : never {
                    throw new LogicException('A guest has no language in the database.');
                },
            ],
        );
        $storage = Stub::makeEmpty(
            UserStorage::class,
            [
                'getState' => [
                    false,
                    null,
                    null,
                ],
            ],
        );
        $guest = new User($storage);
        $resolver = new UserLocaleResolver($guest, $em);

        $I->assertNull($resolver->resolve($I->grabService(Translator::class)));
    }
}
