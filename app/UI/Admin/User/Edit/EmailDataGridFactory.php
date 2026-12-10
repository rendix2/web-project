<?php declare(strict_types=1);

namespace App\UI\Admin\User\Edit;

use App\Model\Entity\UserEntity;

interface EmailDataGridFactory
{
    public function create(UserEntity $userEntity) : EmailDataGrid;
}
