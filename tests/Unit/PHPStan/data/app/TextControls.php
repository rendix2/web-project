<?php declare(strict_types=1);

namespace App\Fixture;

use Nette\Forms\Form;

class TextControls
{
    public mixed $last;

    public function controls(Form $form) : void
    {
        $form->addText('chained')->setRequired()->addRule(Form::MaxLength, 'forms.error.maxLength', 512);
        $form->addText('exactLength')->addRule(Form::Length, 'forms.error.maxLength', 10);
        $form->addText('onlyTheAttribute')->setMaxLength(512);
        $form->addText('argument', 'label', null, 100);
        $form->addText('named', maxLength: 100);
        $form->addPassword('password')->addRule(Form::MaxLength, 'forms.error.maxLength', 512);
        $form->addText('unlimited');
        $form->addEmail('mail')->setRequired();
        $form->addPassword('secret', 'label');
        $form->addTextArea('area')->addRule(Form::MaxLength, 'forms.error.maxLength', 1000);
        $form->addTextArea('freeArea');
        $form->addCheckbox('box');
        $form->addText('otherRule')->addRule(Form::Email, 'forms.error.maxLength');
        $this->last = $form->addText('assigned')->addRule(Form::MaxLength, 'forms.error.maxLength', 512);
        $this->last = $form->addText('assignedUnlimited');
    }
}
