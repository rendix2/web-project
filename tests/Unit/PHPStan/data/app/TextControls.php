<?php declare(strict_types=1);

namespace App\Fixture;

use Nette\Forms\Form;

class TextControls
{
    public mixed $last;

    public function controls(Form $form) : void
    {
        $form->addText('chained')->setRequired()->setMaxLength(512);
        $form->addText('argument', 'label', null, 100);
        $form->addText('named', maxLength: 100);
        $form->addPassword('password')->setMaxLength(512);
        $form->addText('unlimited');
        $form->addEmail('mail')->setRequired();
        $form->addPassword('secret', 'label');
        $form->addTextArea('area')->setMaxLength(1000);
        $form->addTextArea('freeArea');
        $form->addCheckbox('box');
        $this->last = $form->addText('assigned')->setMaxLength(512);
        $this->last = $form->addText('assignedUnlimited');
    }
}
