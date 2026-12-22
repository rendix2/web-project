<?php declare(strict_types=1);

namespace Tests\Negative;

use Codeception\Attribute\DataProvider;
use Codeception\Attribute\Group;
use Codeception\Example;
use Codeception\Util\Locator;
use Nette\Application\BadRequestException;
use Tests\Support\NegativeTester;

/**
 * The links that are sent by e-mail (activation, new password, a new e-mail, cancelling it) refuse a wrong secret and a wrong account in
 * every shape a request can have: an empty key, a key of another length, a key as an array, a text for the number of the account, a
 * number that is not a number of a column. The answer is a page or a refusal (4xx), never a failure, and the waiting account stays as it was.
 */
// serial: the links are rate limited per IP (`make test-parallel`)
#[Group('serial')]
class LinksRefuseWrongSecretsCest
{
    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('links')]
    public function aWrongSecretOrAccountIsRefusedInEveryShape(NegativeTester $I, Example $example) : void
    {
        $link = $example[0];
        assert(is_string($link));
        $user = $I->createUser('neglink', false);
        $before = $this->account($I, $user->id);

        $keys = ['', 'wrong', str_repeat('0', 64), str_repeat('f', 5000), "' OR '1'='1", '../../etc/passwd', '%00', '0'];
        $accounts = [(string) $user->id, '0', '-1', 'abc', '99999999999999999999', '1.5', "1' OR '1'='1", ''];

        foreach ($accounts as $account) {
            foreach ($keys as $key) {
                $this->visit($I, str_replace(['{id}', '{key}'], [rawurlencode($account), rawurlencode($key)], $link));
            }
        }

        $this->visit($I, str_replace(['{id}', '{key}'], [(string) $user->id, '[]=x'], $link) . '&key[]=x&forgetKey[]=x');
        $this->visit($I, preg_replace('~\?.*~', '', $link));

        $I->assertSame($before, $this->account($I, $user->id), $link . ' changed the account.');
    }

    /**
     * @return list<array{string}>
     */
    protected function links() : array
    {
        return [
            ['/web.user.activation/?userId={id}&key={key}'],
            ['/web.user.forget-password.change/?userId={id}&forgetKey={key}'],
            ['/web.user.confirm-email/?userId={id}&key={key}'],
            ['/web.user.cancel-email-change/?userId={id}&key={key}'],
        ];
    }

    private function visit(NegativeTester $I, string $url) : void
    {
        try {
            $I->amOnPage($url);
            $this->press($I, $url);
        } catch (BadRequestException $exception) {
            $I->startFollowingRedirects();
            $I->assertLessThan(500, $exception->getCode(), $url);
        }
    }

    /**
     * The link opens a page with a button (a GET changes nothing): the button with the wrong secret is refused the same way.
     */
    private function press(NegativeTester $I, string $url) : void
    {
        $forms = ['frm-activateForm', 'frm-confirmForm', 'frm-cancelForm'];

        foreach ($forms as $form) {
            if ($I->grabMultiple(Locator::find('form', ['id' => $form]), 'id') === []) {
                continue;
            }

            $I->submitForm(Locator::find('form', ['id' => $form]), []);
            $I->assertTrue($I->em()->isOpen(), $url . ': a database error was caught by pressing the button.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function account(NegativeTester $I, int $id) : array
    {
        $I->em()->clear();
        $row = $I->em()
            ->getConnection()
            ->createQueryBuilder()
            ->select('*')
            ->from('users')
            ->where('id = :id')
            ->setParameter(
                'id',
                $id
            )
            ->executeQuery()
            ->fetchAssociative();
        $I->assertIsArray($row);

        return $row;
    }
}
