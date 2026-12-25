<?php declare(strict_types=1);

namespace Tests\Mutation;

use App\Core\AutoLoginTokenService;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Entity\UserEntity;
use App\Model\Rule\AutoLoginTokenRule;
use App\Model\Rule\ExpiryRule;
use App\Model\Rule\LinkStateRule;
use ArrayObject;
use Codeception\Stub;
use Psr\Clock\ClockInterface;
use Tests\Support\MutationTester;
use Tracy\ILogger;

/**
 * The "stay logged in" tokens (AutoLoginTokenService): the token is 256 random bits as 64 hex characters, only its SHA-256 goes to the
 * database, and removing every token of a user also empties the collection the identity map holds for him.
 *
 * Target: app/Core/AutoLoginTokenService.php
 * Missed because: no test looked at the LENGTH of a token (32 +- 1 random bytes) or at the loaded collection after revokeAll()
 * Found: 2026-12-18 by `make infection`
 */
class AutoLoginTokenServiceCest
{
    public function anIssuedTokenIsSixtyFourHexCharactersAndOnlyItsHashIsStored(MutationTester $I) : void
    {
        $user = $I->createUser('intokissue');
        $other = $I->createUser('intokissueother');
        $tokens = $I->grabService(AutoLoginTokenService::class);

        $token = $tokens->issue($user, '127.0.0.1', 'CZ', 'Agent/1.0');

        $I->assertMatchesRegularExpression('~^[0-9a-f]{64}:[0-9a-f]{64}$~', $token);
        $rows = $I->em()->getRepository(UserAutoLoginEntity::class)->findBy(['user' => $user->id]);
        $I->assertCount(1, $rows);
        [$series, $secret] = explode(':', $token);
        $I->assertSame(hash('sha256', $series), $rows[0]->seriesHash);
        $I->assertSame(hash('sha256', $secret), $rows[0]->tokenHash);
        $I->assertSame('127.0.0.1', $rows[0]->ipAddress);
        $I->assertSame('CZ', $rows[0]->countryCode);
        $I->assertSame('Agent/1.0', $rows[0]->userAgent);
        $I->assertSame([], $I->em()->getRepository(UserAutoLoginEntity::class)->findBy(['user' => $other->id]));
    }

    public function everyIssuedTokenIsDifferent(MutationTester $I) : void
    {
        $user = $I->createUser('intokdiff');
        $tokens = $I->grabService(AutoLoginTokenService::class);

        $first = $tokens->issue($user, '127.0.0.1', null, null);
        $second = $tokens->issue($user, '127.0.0.1', null, null);

        $I->assertNotSame($first, $second);
    }

    public function aRotatedTokenIsSixtyFourHexCharactersAndReplacesTheHash(MutationTester $I) : void
    {
        $user = $I->createUser('intokrotate');
        $tokens = $I->grabService(AutoLoginTokenService::class);
        $old = $tokens->issue($user, '127.0.0.1', null, null);
        $record = $tokens->find($old);
        $I->assertNotNull($record);

        $new = $tokens->rotate($record, $old);

        $I->assertNotNull($new);
        $I->assertMatchesRegularExpression('~^[0-9a-f]{64}:[0-9a-f]{64}$~', $new);
        $I->assertNotSame($old, $new);
        $I->assertSame(explode(':', $old)[0], explode(':', $new)[0], 'The series stays.');
        $I->assertSame(hash('sha256', explode(':', $new)[1]), $record->tokenHash);
        $I->assertSame(hash('sha256', explode(':', $old)[1]), $record->previousTokenHash);
        // the request that comes a moment later with the old cookie replaces nothing
        $I->assertNull($tokens->rotate($record, $old));
        $I->assertSame(hash('sha256', explode(':', $new)[1]), $record->tokenHash);
        $I->assertNotNull($tokens->find($new));
    }

    public function revokingEveryTokenOfUserEmptiesHisLoadedCollectionAndKeepsTheOthers(MutationTester $I) : void
    {
        $user = $I->createUser('intokall');
        $other = $I->createUser('intokallother');
        $tokens = $I->grabService(AutoLoginTokenService::class);
        $tokens->issue($user, '127.0.0.1', null, null);
        $tokens->issue($user, '127.0.0.2', null, null);
        $kept = $tokens->issue($other, '127.0.0.3', null, null);
        $id = $user->id;

        // the user is read again with the collection LOADED (the state of a request that has just read the devices)
        $I->em()->clear();
        $loaded = $I->em()->getRepository(UserEntity::class)->find($id);
        $I->assertNotNull($loaded);
        $I->assertCount(2, $loaded->autoLogins);

        $tokens->revokeAll($loaded);

        $I->assertCount(0, $loaded->autoLogins, 'The collection in the identity map still holds the removed records.');
        $I->assertSame([], $I->em()->getRepository(UserAutoLoginEntity::class)->findBy(['user' => $id]));
        $I->assertNotNull($tokens->find($kept), 'The token of another user was removed.');
    }

    public function revokingOneTokenKeepsTheOtherTokensOfTheSameUser(MutationTester $I) : void
    {
        $user = $I->createUser('intokone');
        $tokens = $I->grabService(AutoLoginTokenService::class);
        $gone = $tokens->issue($user, '127.0.0.1', null, null);
        $kept = $tokens->issue($user, '127.0.0.2', null, null);

        $tokens->revoke($gone);

        $I->assertNull($tokens->find($gone));
        $I->assertNotNull($tokens->find($kept));
    }

    public function aCookieWithAnythingAddedIsRefused(MutationTester $I) : void
    {
        $tokens = $I->grabService(AutoLoginTokenService::class);
        $token = $tokens->issue($I->createUser('intokextra'), '127.0.0.1', null, null);

        $I->assertNull($tokens->find($token . ':more'));
        $I->assertNotNull($tokens->find($token));
    }

    public function aCopiedCookieIsSaidInTheLogWithTheRecordAndTheUser(MutationTester $I) : void
    {
        $user = $I->createUser('intokstolen');
        $messages = new ArrayObject();
        $logger = Stub::makeEmpty(
            ILogger::class,
            [
                'log' => function (mixed $message, mixed $level) use ($messages) : void {
                    $messages->append([$message, $level]);
                },
            ],
        );
        $tokens = new AutoLoginTokenService(
            $I->em(),
            $I->grabService(ClockInterface::class),
            $I->grabService(ExpiryRule::class),
            $I->grabService(LinkStateRule::class),
            $I->grabService(AutoLoginTokenRule::class),
            $logger,
        );
        $token = $tokens->issue($user, '127.0.0.1', null, null);
        $record = $tokens->find($token);
        $I->assertNotNull($record);
        $id = $record->id;
        [$series] = explode(':', $token);

        $I->assertNull($tokens->find($series . ':' . str_repeat('0', 64)));

        $message = 'Stay logged in: an old token came back, the record ' . $id . ' of the user ' . $user->id . ' was ended.';
        $I->assertSame([[$message, ILogger::WARNING]], $messages->getArrayCopy());
    }
}
