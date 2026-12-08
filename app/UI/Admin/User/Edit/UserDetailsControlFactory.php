<?php declare(strict_types=1);

namespace App\UI\Admin\User\Edit;

use App\Forms\Mapper\UserFormMapper;
use App\Forms\UsernameFormControlFactory;
use App\Model\Entity\UserEntity;
use App\Model\Facade\UserFacade;
use App\Service\LastAdministratorService;
use Nette\Localization\Translator;
use Tracy\ILogger;

class UserDetailsControlFactory
{
    public function __construct(
        private readonly Translator                 $translator,
        private readonly ILogger                    $logger,
        private readonly UsernameFormControlFactory $usernames,
        private readonly UserFormMapper             $mapper,
        private readonly UserFacade                 $userFacade,
        private readonly LastAdministratorService   $administrators,
    )
    {
    }

    public function create(UserEntity $userEntity) : UserDetailsControl
    {
        return new UserDetailsControl(
            $userEntity,
            $this->translator,
            $this->logger,
            $this->usernames,
            $this->mapper,
            $this->userFacade,
            $this->administrators,
        );
    }
}
