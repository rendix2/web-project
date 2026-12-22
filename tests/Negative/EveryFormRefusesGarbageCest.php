<?php declare(strict_types=1);

namespace Tests\Negative;

use App\Model\Entity\MailEntity;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserActivationEntity;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Entity\UserEmailChangeRequestEntity;
use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordEntity;
use App\Model\Entity\UserPasswordRequestEntity;
use Codeception\Attribute\DataProvider;
use Codeception\Attribute\Group;
use Codeception\Example;
use Codeception\Util\Locator;
use Doctrine\DBAL\ArrayParameterType;
use Nette\Application\BadRequestException;
use Tests\Support\NegativeTester;
use Throwable;

/**
 * Every form the application renders is walked: the page is opened, its forms are found in the HTML (so a new form is covered without
 * a line here) and each one is sent EMPTY, with every text 5000 characters long, with only its hidden fields, with an unknown field added to an
 * empty form and with every text as an array (a valid form with an unknown field is Negative/UnknownFieldsAreNotAppliedCest). The application may refuse (a message under the field, 4xx) but it must not fail (an exception that
 * is not a 4xx reaches the test as an error) and it must not change anything: the rows of the account and the number of rows of the
 * tables that the forms write to stay as they were.
 */
// serial: the limits of the forms are per IP (`make test-parallel`) and the walk uses them up
#[Group('serial')]
class EveryFormRefusesGarbageCest
{
    private const array COUNTED = [
        UserEntity::class,
        RoleEntity::class,
        UserPasswordEntity::class,
        UserEmailEntity::class,
        MailEntity::class,
        UserActivationEntity::class,
        UserAutoLoginEntity::class,
        UserEmailChangeRequestEntity::class,
        UserPasswordRequestEntity::class,
    ];

    public function _before(NegativeTester $I) : void
    {
        $this->forgetAttempts($I);
    }

    public function _after(NegativeTester $I) : void
    {
        $this->forgetAttempts($I);
    }

    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('pages')]
    public function theFormsOfThePageRefuseGarbage(NegativeTester $I, Example $example) : void
    {
        $who = $example[0];
        $page = $example[1];
        assert(is_string($who) && is_string($page));

        $user = $I->createUser('negform');
        $target = $I->createUser('negtarget');
        $role = $I->em()->getRepository(RoleEntity::class)->findOneBy(['name' => 'Normal']);
        $I->assertNotNull($role, 'The fixture role Normal is missing.');

        if ($who === 'user') {
            $I->login($user->username, NegativeTester::PASSWORD);
        } elseif ($who === 'admin') {
            $I->loginAsAdmin();
        }

        $url = str_replace(['{user}', '{role}'], [$target->uuid->toString(), (string) $role->id], $page);
        $forms = $this->formsOf($I, $url);
        $I->assertNotSame([], $forms, $url . ' has no form to walk.');

        foreach ($forms as $form) {
            $variants = ['empty', 'long', 'hidden only', 'unknown field', 'array'];

            foreach ($variants as $variant) {
                $before = $this->snapshot($I, [$user->id, $target->id], $role->id);

                $this->open($I, $url);
                $this->send($I, $form, $variant);
                $I->assertTrue(
                    $I->em()->isOpen(),
                    $url . ' ' . $form['id'] . ' (' . $variant . '): a database error was caught (the EntityManager is closed): '
                    . 'the value should have been refused by the form.'
                );

                $I->assertSame(
                    $before,
                    $this->snapshot($I, [$user->id, $target->id], $role->id),
                    $url . ' ' . $form['id'] . ' (' . $variant . ') changed something.'
                );
            }
        }
    }

    /**
     * [who looks (visitor | user | admin), the address; {user} = uuid of the account, {role} = id of a role]
     *
     * @return list<array{string, string}>
     */
    protected function pages() : array
    {
        return [
            ['visitor', '/web.user.login/'],
            ['visitor', '/web.user.registration/'],
            ['visitor', '/web.user.forget-password.request/'],
            ['visitor', '/web.user.resend-activation/'],
            ['user', '/web.user.edit/'],
            ['user', '/web.user.change-password/'],
            ['user', '/web.user.change-email/'],
            ['user', '/web.user.delete-account/'],
            ['admin', '/admin.user.create/'],
            ['admin', '/admin.role.create/'],
            ['admin', '/admin.user.edit/default/{user}'],
            ['admin', '/admin.role.edit/default/{role}'],
        ];
    }

    /**
     * The forms of the page as the browser sees them: the id, where it posts, its text fields and the hidden field that names the signal.
     * Found with Locator: the controls of a form have the ids `<form id>-<name>` (Nette), the signal is `<component path>-submit`.
     *
     * @return list<array{id: string, action: string, texts: list<string>, hidden: array<string, string>}>
     */
    private function formsOf(NegativeTester $I, string $url) : array
    {
        $this->open($I, $url);
        $names = [];
        $controlIds = [];

        $types = ['text', 'email', 'password', 'search', 'tel', 'url'];

        foreach ($types as $type) {
            $names = array_merge($names, $I->grabMultiple(Locator::find('input', ['type' => $type]), 'name'));
            $controlIds = array_merge($controlIds, $I->grabMultiple(Locator::find('input', ['type' => $type]), 'id'));
        }

        $names = array_merge($names, $I->grabMultiple(Locator::find('textarea', ['name']), 'name'));
        $controlIds = array_merge($controlIds, $I->grabMultiple(Locator::find('textarea', ['name']), 'id'));
        $forms = [];

        foreach ($I->grabMultiple(Locator::find('form', ['method' => 'post']), 'id') as $id) {
            // the button of the sign out in the navigation is a form without an id (its signal is the one of the page /web.user.logout/): garbage
            // sent to it is a valid sign out, not a refusal
            if ($id === '') {
                continue;
            }

            // the filter of a datagrid is walked by Security/Injection, the inline edit by GridExerciserCest
            if (stripos($id, 'grid') !== false) {
                continue;
            }

            $texts = [];

            foreach ($controlIds as $index => $controlId) {
                if (str_starts_with($controlId, $id . '-')) {
                    $texts[] = $names[$index];
                }
            }

            $action = $I->grabAttributeFrom(Locator::find('form', ['id' => $id]), 'action');
            $I->assertIsString($action);

            $forms[] = [
                'id' => $id,
                'action' => $action,
                'texts' => $texts,
                'hidden' => ['_do' => substr($id, 4) . '-submit'],
            ];
        }

        return $forms;
    }

    /**
     * @param array{id: string, action: string, texts: list<string>, hidden: array<string, string>} $form
     */
    private function send(NegativeTester $I, array $form, string $variant) : void
    {
        $fields = [];

        foreach ($form['texts'] as $name) {
            $fields[$name] = match ($variant) {
                'empty' => '',
                'long' => str_repeat('A', 5000),
                default => '',
            };
        }

        try {
            if ($variant === 'empty' || $variant === 'long') {
                $I->submitForm(Locator::find('form', ['id' => $form['id']]), $fields);
            } else {
                // posted as it is, not through submitForm(): that would add the values the form was rendered with, which is a valid form
                $data = $form['hidden'];

                if ($variant === 'unknown field') {
                    $data += $fields + [
                        'isAdmin' => '1',
                        'roles' => ['1'],
                        'password' => 'x',
                    ];
                } elseif ($variant === 'array') {
                    foreach ($form['texts'] as $name) {
                        $data[$name] = ['x', 'y'];
                    }
                }

                $I->sendAjaxPostRequest($form['action'], $data);
            }
        } catch (BadRequestException $exception) {
            // refused with a 4xx: that is an answer
            $I->assertLessThan(500, $exception->getCode());
            $I->startFollowingRedirects();
        } catch (Throwable $exception) {
            $I->fail($form['id'] . ' (' . $variant . ') failed: ' . $exception::class . ': ' . $exception->getMessage());
        }
    }

    private function open(NegativeTester $I, string $url) : void
    {
        try {
            $I->amOnPage($url);
        } catch (BadRequestException $exception) {
            $I->startFollowingRedirects();
            $I->fail($url . ' is refused (' . $exception->getCode() . ') for the one who walks it.');
        }
    }

    /**
     * The rows of the accounts under test and the number of rows of the tables the forms write to.
     *
     * @param list<int> $userIds
     * @return array{users: list<array<string, mixed>>, counts: array<string, int>, role: array<string, mixed>|false}
     */
    private function snapshot(NegativeTester $I, array $userIds, int $roleId) : array
    {
        $em = $I->em();
        $em->clear();
        $connection = $em->getConnection();
        $users = $connection->createQueryBuilder()
            ->select('*')
            ->from('users')
            ->where('id IN (:ids)')
            ->orderBy('id')
            ->setParameter('ids', $userIds, ArrayParameterType::INTEGER)
            ->executeQuery()
            ->fetchAllAssociative();
        $role = $connection->createQueryBuilder()
            ->select('*')
            ->from('role')
            ->where('id = :id')
            ->setParameter(
                'id',
                $roleId
            )
            ->executeQuery()
            ->fetchAssociative();
        $counts = [];

        foreach (self::COUNTED as $class) {
            $counts[$class] = $em->getRepository($class)->count([]);
        }

        return [
            'users' => $users,
            'counts' => $counts,
            'role' => $role,
        ];
    }

    private function forgetAttempts(NegativeTester $I) : void
    {
        $connection = $I->em()->getConnection();

        $tables = ['user_login_attempt', 'user_password_request_attempt', 'form_attempt'];

        foreach ($tables as $table) {
            $connection->executeStatement('DELETE FROM ' . $table . " WHERE ip_address = '127.0.0.1'::inet");
        }
    }
}
