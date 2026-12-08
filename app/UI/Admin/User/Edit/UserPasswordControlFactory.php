<?php declare(strict_types=1);

namespace App\UI\Admin\User\Edit;

use App\Core\AutoLoginService;
use App\Forms\PasswordFormControlFactory;
use App\Model\Entity\UserEntity;
use App\Model\Facade\UserFacade;
use Nette\Localization\Translator;
use Tracy\ILogger;

class UserPasswordControlFactory
{
    public function __construct(
        private readonly Translator                 $translator,
        private readonly ILogger                    $logger,
        private readonly PasswordFormControlFactory $passwords,
        private readonly UserFacade                 $userFacade,
        private readonly AutoLoginService           $autoLoginService,
    )
    {
    }

    public function create(UserEntity $userEntity) : UserPasswordControl
    {
        return new UserPasswordControl(
            $userEntity,
            $this->translator,
            $this->logger,
            $this->passwords,
            $this->userFacade,
            $this->autoLoginService,
        );
    }
}
