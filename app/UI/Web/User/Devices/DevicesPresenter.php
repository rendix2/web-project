<?php declare(strict_types=1);

namespace App\UI\Web\User\Devices;

use App\Core\Attribute\RequiresLogin;
use App\Core\AutoLoginService;
use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserEntity;
use App\Model\Enum\FlashType;
use App\Model\Facade\SignedInDevicesFacade;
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
        private readonly EntityManagerDecorator $em,
        private readonly Translator             $translator,
        private readonly SignedInDevicesFacade  $devicesFacade,
        private readonly AutoLoginService       $autoLoginService,
    )
    {
        parent::__construct();
    }

    public function renderDefault() : void
    {
        $this->getTemplate()->devices = $this->devicesFacade->devicesOf($this->signedInUser());
        $this->getTemplate()->currentDeviceId = $this->autoLoginService->currentDeviceId($this);
    }

    public function handleSignOut(int $deviceId) : void
    {
        // this device signs out by the logout, not here
        if ($deviceId === $this->autoLoginService->currentDeviceId($this) || !$this->devicesFacade->signOut($this->signedInUser(), $deviceId)) {
            $this->error('Device not found', IResponse::S404_NotFound);
        }

        $this->done('web-user-devices.signedOut');
    }

    public function handleSignOutOthers() : void
    {
        $this->devicesFacade->signOutOthers($this->signedInUser(), $this->autoLoginService->currentDeviceId($this));

        $this->done('web-user-devices.signedOutOthers');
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

    private function signedInUser() : UserEntity
    {
        $userEntity = $this->em->getRepository(UserEntity::class)->findOneBy(['id' => $this->getUser()->getId()]);

        if ($userEntity === null) {
            $this->error('user not found');
        }

        return $userEntity;
    }
}
