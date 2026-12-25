<?php declare(strict_types=1);

namespace Tests\E2E;

use App\Core\AutoLoginAuthenticator;
use App\Model\Entity\UserAutoLoginEntity;
use Codeception\Util\Locator;
use Psr\Clock\ClockInterface;
use Tests\Support\E2ETester;

/**
 * Way 7: "stay logged in" keeps a user signed in after the session is lost (the cookie holds a token, the database only its hash, the token is
 * replaced at every use); without the checkbox nothing is remembered.
 */
class StayLoggedInCest
{
    private const string SESSION_COOKIE = 'PHPSESSID';

    public function theTokenBringsTheUserBackAfterTheSessionIsLost(E2ETester $I) : void
    {
        $user = $I->createUser('e2estay');
        $other = $I->createUser('e2estayother');

        $I->signInInBrowser($user->username, E2ETester::PASSWORD, true);

        // ONE record of this user: only the hash of the token, valid for 30 days, none for the other user
        $rows = $I->em()->getRepository(UserAutoLoginEntity::class)->findBy(['user' => $user->id]);
        $I->assertCount(1, $rows);
        $first = $rows[0];
        $token = $I->grabCookie(AutoLoginAuthenticator::COOKIE_NAME);
        $I->assertIsString($token);
        // the browser keeps the value as the header sent it, the colon encoded
        $token = rawurldecode($token);
        $I->assertMatchesRegularExpression('~^[0-9a-f]{64}:[0-9a-f]{64}$~', $token);
        $I->assertSame(hash('sha256', explode(':', $token)[0]), $first->seriesHash);
        $I->assertSame(hash('sha256', explode(':', $token)[1]), $first->tokenHash);
        $now = $I->grabService(ClockInterface::class)->now();
        $I->assertGreaterThan($now->modify('+29 days'), $first->validUntil);
        $I->assertLessThan($now->modify('+31 days'), $first->validUntil);
        $I->assertSame([], $I->em()->getRepository(UserAutoLoginEntity::class)->findBy(['user' => $other->id]));

        // the session is lost (a closed browser): the token signs the user in again and is replaced
        $I->assertNotNull($I->grabCookie(self::SESSION_COOKIE));
        $I->resetCookie(self::SESSION_COOKIE);
        $I->amOnPage('/web.user.devices/');
        $I->waitForMessage('Toto zařízení');

        $I->em()->clear();
        $after = $I->em()->getRepository(UserAutoLoginEntity::class)->findBy(['user' => $user->id]);
        $I->assertCount(1, $after);
        $I->assertSame($first->id, $after[0]->id);
        $I->assertNotSame($first->tokenHash, $after[0]->tokenHash);
        $newToken = $I->grabCookie(AutoLoginAuthenticator::COOKIE_NAME);
        $I->assertIsString($newToken);
        // the browser keeps the value as the header sent it, the colon encoded
        $newToken = rawurldecode($newToken);
        $I->assertNotSame($token, $newToken);
        $I->assertSame(hash('sha256', explode(':', $newToken)[1]), $after[0]->tokenHash);

        // past the grace of the replaced token
        $after[0]->rotatedAt = $now->modify('-1 minute');
        $I->em()->flush();

        // the replaced token is dead: with the OLD cookie the user is a visitor
        $I->resetCookie(self::SESSION_COOKIE);
        $I->setCookie(AutoLoginAuthenticator::COOKIE_NAME, $token);
        $I->amOnPage('/web.user.devices/');
        $I->seeElement(Locator::find('form', ['id' => 'frm-loginForm']));
        // a copied cookie ends the record
        $I->assertSame([], $I->em()->getRepository(UserAutoLoginEntity::class)->findBy(['user' => $user->id]));
    }

    public function withoutTheCheckboxNothingIsRemembered(E2ETester $I) : void
    {
        $user = $I->createUser('e2enostay');

        $I->signInInBrowser($user->username, E2ETester::PASSWORD);

        $I->assertSame([], $I->em()->getRepository(UserAutoLoginEntity::class)->findBy(['user' => $user->id]));
        $I->assertNull($I->grabCookie(AutoLoginAuthenticator::COOKIE_NAME));

        $I->resetCookie(self::SESSION_COOKIE);
        $I->amOnPage('/web.user.devices/');
        $I->seeElement(Locator::find('form', ['id' => 'frm-loginForm']));
    }

    public function signingOutForgetsTheDevice(E2ETester $I) : void
    {
        $user = $I->createUser('e2estayout');

        $I->signInInBrowser($user->username, E2ETester::PASSWORD, true);
        $I->assertCount(1, $I->em()->getRepository(UserAutoLoginEntity::class)->findBy(['user' => $user->id]));

        $I->signOutInBrowser();

        $I->em()->clear();
        $I->assertSame([], $I->em()->getRepository(UserAutoLoginEntity::class)->findBy(['user' => $user->id]));
        $I->assertNull($I->grabCookie(AutoLoginAuthenticator::COOKIE_NAME));
        $I->amOnPage('/web.user.devices/');
        $I->seeElement(Locator::find('form', ['id' => 'frm-loginForm']));
    }
}
