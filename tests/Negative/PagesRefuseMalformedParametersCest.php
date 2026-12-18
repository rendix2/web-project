<?php declare(strict_types=1);

namespace Tests\Negative;

use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Nette\Application\BadRequestException;
use Tests\Support\NegativeTester;

/**
 * Every page gets the parameters nobody should send: a page number that is not a number, a negative or a huge one, an unknown language,
 * an unknown signal, a parameter that is an array. The page answers (200, a refusal 4xx, the login) and never fails.
 */
class PagesRefuseMalformedParametersCest
{
    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('pages')]
    public function aPageAnswersToMalformedParameters(NegativeTester $I, Example $example) : void
    {
        $who = $example[0];
        $page = $example[1];
        assert(is_string($who) && is_string($page));
        $user = $I->createUser('negparam');

        if ($who === 'user') {
            $I->login($user->username, NegativeTester::PASSWORD);
        } elseif ($who === 'admin') {
            $I->loginAsAdmin();
        }

        $url = str_replace('{user}', $user->uuid->toString(), $page);
        $garbage = [
            'page=abc',
            'page=-5',
            'page=0',
            'page=99999999999999999999',
            'page[]=1',
            'locale=zz',
            'locale[]=cs',
            'do=nope',
            'do=',
            'do[]=x',
            'grid-page=abc',
            'grid-perPage=-1',
            'grid-perPage=999999',
            'grid-sort[username]=sideways',
            'grid-sort[nothing]=ASC',
            'grid-filter[username][]=x',
            'id[]=1',
            'action=nothing',
            'presenter=Admin:User:List',
        ];

        foreach ($garbage as $query) {
            try {
                $I->amOnPage($url . (str_contains($url, '?') ? '&' : '?') . $query);
            } catch (BadRequestException $exception) {
                $I->startFollowingRedirects();
                $I->assertLessThan(500, $exception->getCode(), $url . '?' . $query);
            }
        }
    }

    /**
     * [who looks, the address]
     *
     * @return list<array{string, string}>
     */
    protected function pages() : array
    {
        return [
            ['visitor', '/'],
            ['visitor', '/web.user.login/'],
            ['visitor', '/web.user.registration/'],
            ['user', '/web.user.login-history/'],
            ['user', '/web.user.devices/'],
            ['user', '/web.user.edit/'],
            ['admin', '/admin.user.list/'],
            ['admin', '/admin.login-history.list/'],
            ['admin', '/admin.role.list/'],
            ['admin', '/admin.user.edit/default/{user}'],
        ];
    }
}
