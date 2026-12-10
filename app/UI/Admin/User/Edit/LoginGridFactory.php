<?php declare(strict_types=1);

namespace App\UI\Admin\User\Edit;

use App\Model\Entity\UserEntity;

interface LoginGridFactory
{
    public function create(UserEntity $userEntity) : LoginGrid;
}
