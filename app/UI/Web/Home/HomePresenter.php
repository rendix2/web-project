<?php declare(strict_types=1);

namespace App\UI\Web\Home;

use App\Core\DevelopmentMode;
use Nette\Application\UI\Presenter;

class HomePresenter extends Presenter
{
    public function __construct(private readonly DevelopmentMode $developmentMode)
    {
        parent::__construct();
    }

    public function renderDefault() : void
    {
        $this->getTemplate()->development = $this->developmentMode->enabled;
    }
}
