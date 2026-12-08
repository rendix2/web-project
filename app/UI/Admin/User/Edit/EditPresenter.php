<?php declare(strict_types=1);

namespace App\UI\Admin\User\Edit;

use App\Core\Attribute\RequiresPermission;
use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserEntity;
use App\Model\Enum\AccessResource;
use Contributte\Datagrid\Datagrid;
use Nette\Application\UI\Presenter;
use Nette\Http\IResponse;

#[RequiresPermission(AccessResource::Users)]
class EditPresenter extends Presenter
{
    private UserEntity $userEntity;

    public function __construct(
        private readonly EntityManagerDecorator     $em,
        private readonly RoleDataGrid               $roleDataGrid,
        private readonly EmailDataGrid              $emailDataGrid,
        private readonly PasswordHistoryGrid        $passwordHistoryGrid,
        private readonly LoginGrid                  $loginGrid,
        private readonly UserDetailsControlFactory  $userDetails,
        private readonly UserEmailControlFactory    $userEmail,
        private readonly UserPasswordControlFactory $userPassword,
    )
    {
        parent::__construct();
    }

    public function actionDefault(string $uuid) : void
    {
        $userEntity = $this->em
            ->getRepository(UserEntity::class)
            ->findOneBy(
                [
                    'uuid' => $uuid,
                ]
            );

        if ($userEntity === null) {
            $this->error('User not found', IResponse::S404_NotFound);
        }

        $this->userEntity = $userEntity;
    }

    public function renderDefault(string $uuid) : void
    {
        $this->getTemplate()->userEntity = $this->userEntity;
    }

    protected function createComponentUserDetails() : UserDetailsControl
    {
        return $this->userDetails->create($this->userEntity);
    }

    protected function createComponentUserEmail() : UserEmailControl
    {
        $control = $this->userEmail->create($this->userEntity);
        $control->onSaved[] = function () : void {
            $this['emailsGrid']->reload();
        };

        return $control;
    }

    protected function createComponentUserPassword() : UserPasswordControl
    {
        $control = $this->userPassword->create($this->userEntity);
        $control->onSaved[] = function () : void {
            $this['passwordHistoryGrid']->reload();
        };

        return $control;
    }

    protected function createComponentRolesGrid() : Datagrid
    {
        return $this->roleDataGrid
            ->setUserEntity($this->userEntity)
            ->create();
    }

    protected function createComponentEmailsGrid() : Datagrid
    {
        return $this->emailDataGrid
            ->setUserEntity($this->userEntity)
            ->create();
    }

    protected function createComponentPasswordHistoryGrid() : Datagrid
    {
        return $this->passwordHistoryGrid
            ->setUserEntity($this->userEntity)
            ->create();
    }

    protected function createComponentLoginsGrid() : Datagrid
    {
        return $this->loginGrid
            ->setUserEntity($this->userEntity)
            ->create();
    }
}
