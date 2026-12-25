<?php declare(strict_types=1);

namespace App\UI\Web\User\Devices;

use App\Core\Attribute\RequiresLogin;
use App\Core\AutoLoginService;
use App\Core\SignedInUser;
use App\Forms\IconBootstrapForm;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Model\Enum\FlashType;
use App\Model\Facade\SignedInDevicesFacade;
use App\Model\Rule\DeviceRule;
use Nette\Application\UI\Presenter;
use Nette\Http\IResponse;
use Nette\Localization\Translator;
use stdClass;

/**
 * class DevicesPresenter
 *
 * @package App\UI\Web\User\Devices
 */
#[RequiresLogin]
class DevicesPresenter extends Presenter
{
    public function __construct(
        private readonly SignedInUser $signedInUser,
        private readonly Translator             $translator,
        private readonly SignedInDevicesFacade  $devicesFacade,
        private readonly AutoLoginService       $autoLoginService,
        private readonly DeviceRule             $deviceRule,
    )
    {
        parent::__construct();
    }

    public function renderDefault() : void
    {
        $devices = $this->devicesFacade->devicesOf($this->signedInUser->get());
        $currentDeviceId = $this->autoLoginService->currentDeviceId($this);
        $thisDevice = [];

        foreach ($devices as $device) {
            $thisDevice[$device->id] = $this->deviceRule->isThisDevice($device->id, $currentDeviceId);
        }

        $this->getTemplate()->devices = $devices;
        $this->getTemplate()->thisDevice = $thisDevice;
    }

    public function handleSignOut(int $deviceId) : void
    {
        // this device signs out by the logout, not here
        $isThisDevice = $this->deviceRule->isThisDevice($deviceId, $this->autoLoginService->currentDeviceId($this));

        if ($isThisDevice || !$this->devicesFacade->signOut($this->signedInUser->get(), $deviceId)) {
            $this->error('Device not found', IResponse::S404_NotFound);
        }

        $this->done('web-user-devices.signedOut');
    }

    public function signOutOthersFormSuccess() : void
    {
        $user = $this->signedInUser->get();
        $this->devicesFacade->signOutOthers($user, $this->autoLoginService->currentDeviceId($this));
        $this->autoLoginService->keepThisSession($this, $user);

        $this->done('web-user-devices.signedOutOthers');
    }

    protected function createComponentSignOutOthersForm() : IconBootstrapForm
    {
        $form = new IconBootstrapForm();
        $form->setTranslator($this->translator);

        $form->addSubmit('signOutOthers', 'web-user-devices.signOutOthers')
            ->setHtmlAttribute('class', 'btn-sm btn-outline-danger')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-sign-out-alt');

        $form->onSuccess[] = $this->signOutOthersFormSuccess(...);

        return $form;
    }

    private function done(string $key) : never
    {
        $flash = new stdClass();
        $flash->place = 'general';
        $flash->type = FlashType::Success;
        $flash->message = $this->translator->translate($key);

        $this->flashMessage($flash);
        $this->redirect('this');
    }
}
