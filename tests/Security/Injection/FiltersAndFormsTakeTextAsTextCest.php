<?php declare(strict_types=1);

namespace Tests\Security\Injection;

use App\Model\Entity\UserEntity;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Codeception\Util\Locator;
use Tests\Support\SecurityTester;

/**
 * What a visitor types into a filter, a form or an address is data, never part of a query or of a path: no payload makes a page
 * answer 500, leaves a rows of an other account in a filter, or drops anything. The payloads are the classic ones (a quote that
 * closes the string, a comment, a second statement, LIKE wildcards, a backslash, a path that climbs, a long text, accents).
 */
class FiltersAndFormsTakeTextAsTextCest
{
    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('payloads')]
    public function theFiltersOfTheAdministrationAnswerWithoutAnError(SecurityTester $I, Example $example) : void
    {
        $payload = $example[0];
        assert(is_string($payload));
        $I->loginAsAdmin();
        $before = $I->em()->getRepository(UserEntity::class)->count([]);

        $filtersByUrl = [
            '/admin.user.list/' => ['username', 'email', 'name', 'surname'],
            '/admin.role.list/' => ['name'],
            '/admin.login-history.list/' => ['username'],
        ];

        foreach ($filtersByUrl as $url => $filters) {
            foreach ($filters as $filter) {
                $I->amOnPage($url . '?' . http_build_query(['grid-filter' => [$filter => $payload]]));
                $I->seeResponseCodeIs(200);
            }
        }

        $I->assertSame($before, $I->em()->getRepository(UserEntity::class)->count([]), 'A filter changed the number of users.');
    }

    public function aQuoteDoesNotWidenTheFilter(SecurityTester $I) : void
    {
        $label = 'inj' . random_int(100000, 999999);
        $I->createUser($label . 'a');
        $I->createUser($label . 'b');
        $I->loginAsAdmin();

        $I->amOnPage('/admin.user.list/?' . http_build_query(['grid-filter' => ['username' => $label . "a' OR '1'='1"]]));

        $I->dontSee($label . 'a');
        $I->dontSee($label . 'b');
        $I->dontSee('TestUsername');
    }

    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('payloads')]
    public function theLoginFormRefusesPayloadLikeAnyWrongName(SecurityTester $I, Example $example) : void
    {
        $payload = $example[0];
        assert(is_string($payload));

        $I->amOnPage('/web.user.login/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-loginForm']),
            [
                'username' => $payload,
                'password' => $payload,
            ],
        );
        $I->seeResponseCodeIs(200);

        $I->amOnPage('/web.user.edit/');
        $I->seeInCurrentUrl('/web.user.login/');
    }

    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('addresses')]
    public function aMalformedAddressIsNotFoundNotAnError(SecurityTester $I, Example $example) : void
    {
        $url = $example[0];
        assert(is_string($url));
        $I->loginAsAdmin();

        $I->seePageIsRefused($url, 404);
    }

    /**
     * @return list<array{string}>
     */
    protected function payloads() : array
    {
        return [
            ["' OR '1'='1"],
            ["'; DROP TABLE users; --"],
            ['" OR ""="'],
            ["admin'--"],
            ['\\'],
            ['%'],
            ['_'],
            ['../../etc/passwd'],
            ['${7*7}{{7*7}}'],
            [str_repeat('A', 5000)],
            ['Žluťoučký kůň úpěl ďábelské ódy'],
        ];
    }

    /**
     * @return list<array{string}>
     */
    protected function addresses() : array
    {
        return [
            ['/web.user.view/default/../../etc/passwd'],
            ['/web.user.view/default/%2e%2e%2f%2e%2e%2fetc%2fpasswd'],
            ['/web.user.view/default/00000000-0000-0000-0000-000000000000'],
            ["/web.user.view/default/'%20OR%20'1'='1"],
            ['/admin.user.edit/default/not-an-id'],
            ['/admin.role.edit/default/1%20OR%201=1'],
        ];
    }
}
