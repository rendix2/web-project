<?php declare(strict_types=1);

namespace Tests\Regression\Security;

use App\Forms\PasswordFormControlFactory;
use Nette\Forms\Form;
use Tests\Support\RegressionTester;

/**
 * Symptom: a password known from a data breach was accepted by every form.
 * Cause: the request of the range had no host (a relative address and a client without base_uri), it failed every time and the
 * failure was swallowed.
 * Fix: the client of the breached passwords has its address; a failure of the service is logged and the password goes on.
 * Found: 2026-12-25
 * Fails without the fix: the breached password passes.
 *
 * The service is web-project-wiremock (config/env/testDatabase.neon), never the real one.
 */
class ABreachedPasswordIsRefusedCest
{
    public function theBreachedPasswordIsRefusedAndAnotherIsNot(RegressionTester $I) : void
    {
        $I->assertNotSame([], $this->errors($I, 'Breached-Passw0rd-1'));
        $I->assertSame([], $this->errors($I, 'Another-Passw0rd-1'));
    }

    public function aServiceThatFailsLetsThePasswordThrough(RegressionTester $I) : void
    {
        $I->assertSame([], $this->errors($I, 'Broken-Service-Passw0rd-1'));
    }

    /**
     * @return list<string>
     */
    private function errors(RegressionTester $I, string $password) : array
    {
        $form = new Form();
        $control = $I->grabService(PasswordFormControlFactory::class)->create('Password');
        $form->addComponent($control, 'password');
        $control->setValue($password);
        $control->validate();
        $errors = [];

        foreach ($control->getErrors() as $error) {
            $errors[] = (string) $error;
        }

        return $errors;
    }
}
