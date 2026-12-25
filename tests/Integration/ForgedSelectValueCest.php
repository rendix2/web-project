<?php declare(strict_types=1);

namespace Tests\Integration;

use Contributte\Translation\Translator;
use Nette\Forms\Form;
use Tests\Support\IntegrationTester;

/**
 * A select that got a value it does not offer says so in the language of the page (`SelectBox::Valid`, DI/ServicesExtension).
 * Nette shows this message for a select without a prompt that is not required (here a filter of a datagrid), so the form is built
 * in the test. A forged value reads as no value, which is what an unsubmitted form has.
 */
class ForgedSelectValueCest
{
    public function theMessageOfValueNotOfferedIsTranslated(IntegrationTester $I) : void
    {
        $form = new Form();
        $form->setTranslator($I->grabService(Translator::class));
        $select = $form->addSelect('state', 'messages.operationFailed', [1 => 'messages.operationFailed']);

        $select->validate();

        $I->assertSame(['Vyberte platnou hodnotu.'], $select->getErrors());
    }
}
