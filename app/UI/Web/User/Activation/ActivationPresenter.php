<?php declare(strict_types=1);

namespace App\UI\Web\User\Activation;

use App\Model\Enum\FlashType;
use App\Model\Facade\ActivationFacade;
use Nette\Application\UI\Presenter;
use Nette\Localization\Translator;
use stdClass;

class ActivationPresenter extends Presenter
{
    public function __construct(
        private readonly ActivationFacade $activations,
        private readonly Translator       $translator,
    )
    {
        parent::__construct();
    }

    public function actionDefault(string $userId, string $key) : void
    {
        if (!$this->activations->activate($userId, $key)) {
            $this->error('Invalid activation key');
        }

        $flash = new stdClass();
        $flash->place = 'general';
        $flash->type = FlashType::Success;
        $flash->message = $this->translator->translate('web-user-activation.success');

        $this->flashMessage($flash);
        $this->redrawControl('flashes');

        $this->redirect(':Web:User:Login:default');
    }
}
