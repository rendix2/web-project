<?php declare(strict_types=1);

namespace Tests\Performance;

use App\Model\Entity\UserLoginEntity;
use App\Model\Enum\LoginMethod;
use Codeception\Util\Locator;
use DateTimeImmutable;
use Tests\Support\PerformanceTester;

/**
 * A list runs the SAME number of SQL statements for few rows and for many: a statement per row is an N+1 (a joined entity that was
 * not selected stays a lazy object and each read of it is a query, see tests/Unit/JoinsAreSelectedCest, which only reads the source).
 */
class QueryScalingCest
{
    /** the grid shows 10 rows a page: 2 rows against 9 */
    public function theListOfUsersDoesNotAskForEveryRow(PerformanceTester $I) : void
    {
        $label = 'perfscale' . random_int(100000, 999999);
        $I->createUser($label . 'a');
        $I->createUser($label . 'b');
        $I->loginAsAdmin();
        $url = '/admin.user.list/?' . http_build_query(['grid-filter' => ['username' => $label]]);

        $few = $I->queriesOf(
            static function () use ($I, $url) : void {
                $I->amOnPage($url);
            },
        );
        $I->seeNumberOfElements(Locator::find('tr', ['data-id']), 2);

        for ($i = 0; $i < 7; $i++) {
            $I->createUser($label . 'x' . $i);
        }

        $many = $I->queriesOf(
            static function () use ($I, $url) : void {
                $I->amOnPage($url);
            },
        );
        $I->seeNumberOfElements(Locator::find('tr', ['data-id']), 9);

        $I->assertSame(count($few), count($many), "The list of users runs a statement per row:\n" . implode("\n", $many));
    }

    public function theOwnLoginHistoryDoesNotAskForEveryRow(PerformanceTester $I) : void
    {
        $user = $I->createUser('perfhistory');
        $I->login($user->username, PerformanceTester::PASSWORD);
        $few = $I->queriesOf(
            static function () use ($I) : void {
                $I->amOnPage('/web.user.login-history/');
            },
        );

        $em = $I->em();

        for ($i = 0; $i < 12; $i++) {
            $login = new UserLoginEntity(new DateTimeImmutable());
            $login->user = $user;
            $login->method = LoginMethod::Password;
            $login->ipAddress = '198.51.100.' . ($i + 1);
            $em->persist($login);
        }

        $em->flush();

        $many = $I->queriesOf(
            static function () use ($I) : void {
                $I->amOnPage('/web.user.login-history/');
            },
        );

        $I->assertSame(count($few), count($many), "The login history runs a statement per row:\n" . implode("\n", $many));
    }
}
