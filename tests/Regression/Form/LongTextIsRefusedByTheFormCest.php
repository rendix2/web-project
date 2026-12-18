<?php declare(strict_types=1);

namespace Tests\Regression\Form;

use App\Model\Entity\RoleEntity;
use Codeception\Attribute\DataProvider;
use Codeception\Example;
use Codeception\Util\Locator;
use Tests\Support\RegressionTester;

/**
 * A text longer than its column is refused by the form with a message under the field.
 *
 * Symptom: a name of 5000 characters in the form of the profile, of a role or of an account was a database error ("value too long for
 * type character varying(512)", the EntityManager closed, a 500) instead of a message under the field.
 * Cause: `setMaxLength(512)` of Nette is only the `maxlength` attribute of the browser, the server checks nothing; only the forms that had
 * another invalid field were refused by accident.
 * Fix: `Forms\IconBootstrapForm::validate()` adds the rule MaxLength (translated, `forms.error.maxLength`) to every text control that has a
 * maxlength; the PHPStan rule TextControlNeedsMaxLengthRule requires a maximum length of every text control of the application.
 * Found: 2026-12-18 by the Negative tests (EveryFormRefusesGarbageCest).
 * Fails without the fix: the page answers with the database error and the EntityManager of the test is closed (asserted by isOpen()).
 */
class LongTextIsRefusedByTheFormCest
{
    /**
     * @param Example<int, string> $example
     */
    #[DataProvider('forms')]
    public function theFormAnswersWithMessageNotError(RegressionTester $I, Example $example) : void
    {
        [$who, $page, $form, $field] = [$example[0], $example[1], $example[2], $example[3]];
        assert(is_string($who) && is_string($page) && is_string($form) && is_string($field));

        $user = $I->createUser('longtext');
        $role = $I->em()->getRepository(RoleEntity::class)->findOneBy(['name' => 'Normal']);
        $I->assertNotNull($role);

        if ($who === 'admin') {
            $I->loginAsAdmin();
        } else {
            $I->login($user->username, RegressionTester::PASSWORD);
        }

        $I->amOnPage(str_replace(['{user}', '{role}'], [$user->uuid->toString(), (string) $role->id], $page));
        $I->submitForm(Locator::find('form', ['id' => $form]), [$field => str_repeat('A', 513)]);

        $I->assertTrue($I->em()->isOpen(), 'The database refused the text: the form did not.');
        $I->seeResponseCodeIs(200);
        $I->see('nejvýše 512 znaků');
    }

    public function aTextOfTheMaximumLengthIsStillAccepted(RegressionTester $I) : void
    {
        $user = $I->createUser('maxtext');
        $I->login($user->username, RegressionTester::PASSWORD);

        $I->amOnPage('/web.user.edit/');
        $I->submitForm(
            Locator::find('form', ['id' => 'frm-editForm']),
            [
                'name' => str_repeat('B', 512),
                'surname' => 'Surname',
            ],
        );

        $I->assertTrue($I->em()->isOpen());
        $I->dontSee('nejvýše 512 znaků');
    }

    /**
     * @return list<array{string, string, string, string}>
     */
    protected function forms() : array
    {
        // [who, page, form, field]
        return [
            ['user', '/web.user.edit/', 'frm-editForm', 'name'],
            ['user', '/web.user.edit/', 'frm-editForm', 'surname'],
            ['admin', '/admin.role.create/', 'frm-createForm', 'name'],
            ['admin', '/admin.user.edit/default/{user}', 'frm-userDetails-form', 'name'],
            ['admin', '/admin.role.edit/default/{role}', 'frm-editForm', 'name'],
        ];
    }
}
