<?php declare(strict_types=1);

namespace App\UI\Admin\User\Edit;

use App\Forms\EmailFormControlFactory;
use App\Model\Entity\UserEntity;
use App\Model\Facade\AdminUserEmailFacade;
use Nette\Localization\Translator;
use Tracy\ILogger;

class UserEmailControlFactory
{
    public function __construct(
        private readonly Translator              $translator,
        private readonly ILogger                 $logger,
        private readonly EmailFormControlFactory $emails,
        private readonly AdminUserEmailFacade              $emailFacade,
        private readonly OwnPasswordConfirmation $confirmation,
    )
    {
    }

    public function create(UserEntity $userEntity) : UserEmailControl
    {
        return new UserEmailControl(
            $userEntity,
            $this->translator,
            $this->logger,
            $this->emails,
            $this->emailFacade,
            $this->confirmation,
        );
    }
}
