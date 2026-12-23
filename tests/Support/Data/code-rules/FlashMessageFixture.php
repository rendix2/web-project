<?php declare(strict_types=1);

namespace Tests\Support\Data\CodeRules;

use Nette\Application\UI\Presenter;
use stdClass;

class FlashMessageFixture extends Presenter
{
    public function strings(?string $nullable, mixed $anything, string|stdClass $either) : void
    {
        $this->flashMessage('text'); // expect: flashMessage.stringNotStdClass
        $this->flashMessage($nullable); // expect: flashMessage.stringNotStdClass
        $this->flashMessage($anything); // expect: flashMessage.stringNotStdClass
        $this->flashMessage($either); // expect: flashMessage.stringNotStdClass
    }

    public function objects() : void
    {
        $flash = new stdClass();
        $flash->message = 'text';

        $this->flashMessage($flash);
    }
}
