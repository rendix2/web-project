<?php declare(strict_types=1);

namespace App\Core;

use App\Model\Enum\AccessResource;
use App\Model\Enum\BuiltInRole;
use Nette\Security\Authorizator;
use Nette\Security\Permission;

/**
 * THE one place that says which role may do what (`$user->isAllowed(AccessResource::Users->value)`), a Nette\Security\Permission
 * filled here. A role that is only in the database is unknown to it and may nothing (Permission alone throws for it).
 */
final class AccessAuthorizator implements Authorizator
{
    private readonly Permission $permission;

    public function __construct()
    {
        $this->permission = new Permission();

        foreach (BuiltInRole::cases() as $role) {
            $this->permission->addRole($role->value);
        }

        foreach (AccessResource::cases() as $resource) {
            $this->permission->addResource($resource->value);
        }

        $this->permission->allow(BuiltInRole::Admin->value);
    }

    public function isAllowed(?string $role, ?string $resource, ?string $privilege) : bool
    {
        if ($role !== null && !$this->permission->hasRole($role)) {
            return false;
        }

        return $this->permission->isAllowed($role, $resource, $privilege);
    }
}
